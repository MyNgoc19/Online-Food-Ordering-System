<?php

namespace App\Services\Delivery;

use App\Enums\DeliveryEventEnum;
use App\Enums\GhnStatusEnum;
use App\GHN\Services\GhnService;
use App\Models\Delivery;
use App\Repositories\Contracts\DeliveryLogRepositoryInterface;
use App\Repositories\Contracts\DeliveryRepositoryInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * PHÍA GHI (CQRS Command) – giống PaymentService bên hệ thống học phí:
 *   create_payment()  ↔  create()         gọi đối tác tạo giao dịch + lưu bản ghi + ghi log CREATED
 *   handle_ipn()      ↔  handleWebhook()  kiểm tra → khóa dòng → cập nhật trạng thái → ghi log
 *   (không có)        ↔  cancel()
 */
class DeliveryCommandService
{
    public function __construct(
        private GhnService $ghn,
        private DeliveryRepositoryInterface $deliveries,
        private DeliveryLogRepositoryInterface $logs,
    ) {}

    // order-service gọi khi bếp nấu xong. Quy tắc: 1 đơn hàng chỉ có 1 vận đơn
    public function create(array $data): Delivery
    {
        if ($this->deliveries->findByOrderId($data['order_id'])) {
            throw new \DomainException('Đơn hàng này đã có vận đơn giao hàng.');
        }

        // Gọi GHN trước: GHN lỗi thì không lưu gì cả
        $ghn = $this->ghn->createOrder($data);

        return DB::transaction(function () use ($data, $ghn) {
            $delivery = $this->deliveries->create([
                ...collect($data)->except('items')->all(),
                'ghn_order_code' => $ghn['order_code'],
                'fee' => $ghn['total_fee'] ?? 0,
                'expected_delivery_time' => isset($ghn['expected_delivery_time']) ? Carbon::parse($ghn['expected_delivery_time']) : null,
                'status' => GhnStatusEnum::READY_TO_PICK->value,
            ]);

            $this->logs->save($delivery, [
                'event' => DeliveryEventEnum::CREATED->value,
                'ghn_status' => GhnStatusEnum::READY_TO_PICK->value,
                'message' => "Đã tạo vận đơn GHN {$ghn['order_code']}",
                'happened_at' => now(),
            ]);

            return $delivery->load('logs');
        });
    }

    /**
     * order-service gọi khi NHÀ HÀNG hủy đơn đã có vận đơn (vd: khách không nghe máy, sai địa chỉ).
     * KHÁCH không bao giờ đi tới đây: khách chỉ được hủy khi đơn chưa "Đang chuẩn bị",
     * lúc đó bếp chưa nấu → chưa có vận đơn → order-service tự hủy, không gọi delivery-service.
     * Trả về ['delivery' => ..., 'msg' => ...]
     *
     * - Gọi lại nhiều lần vẫn an toàn (idempotent): order-service bị timeout rồi gọi lại,
     *   lần trước thật ra đã hủy xong → lần sau trả 200 "đã hủy trước đó", KHÔNG báo lỗi.
     * - Khóa dòng (lockForUpdate) trong lúc gọi GHN: webhook "picked" tới cùng lúc phải chờ,
     *   không có chuyện vừa ghi "đã hủy" vừa ghi "đã lấy hàng".
     * - GHN đã hủy nhưng DB lỗi khi lưu → GHN sẽ gửi webhook "cancel" → handleWebhook tự cập nhật lại.
     */
    public function cancel(string $orderId, ?string $reason = null): array
    {
        return DB::transaction(function () use ($orderId, $reason) {
            $delivery = $this->deliveries->findByOrderIdForUpdate($orderId)
                ?? throw new NotFoundHttpException('Đơn này chưa có vận đơn giao hàng.');

            if ($delivery->status === GhnStatusEnum::CANCEL->value) {
                return ['delivery' => $delivery->load('logs'), 'msg' => 'Vận đơn đã được hủy trước đó.'];
            }

            if (! $delivery->statusEnum()?->canCancel()) {
                throw new \DomainException('Vận đơn đang ở trạng thái "'.GhnStatusEnum::labelOf($delivery->status).'", không hủy được nữa.');
            }

            // GHN từ chối (vd shipper vừa lấy hàng mà webhook chưa tới) → 409 kèm lý do của GHN, DB giữ nguyên
            $this->ghn->cancelOrder($delivery->ghn_order_code);

            $this->deliveries->update($delivery, ['status' => GhnStatusEnum::CANCEL->value]);
            $this->logs->save($delivery, [
                'event' => DeliveryEventEnum::CANCELLED->value,
                'ghn_status' => GhnStatusEnum::CANCEL->value,
                'message' => $reason ?: 'Hủy vận đơn',
                'happened_at' => now(),
            ]);

            return ['delivery' => $delivery->load('logs'), 'msg' => 'Đã hủy vận đơn GHN.'];
        });
    }

    /**
     * GHN gọi về khi vận đơn đổi trạng thái – giống handle_ipn của VNPAY.
     * Trả về ['success' => bool, 'msg' => ...]; mọi trường hợp đều trả HTTP 200 để GHN không gửi lại.
     * Riêng token sai → 403 (không phải GHN gọi).
     */
    public function handleWebhook(array $payload, ?string $token): array
    {
        // 1. Đúng là GHN gọi? (≈ verify_ipn_response → RspCode 97)
        if (! $this->ghn->verifyWebhook($token)) {
            throw new AccessDeniedHttpException('Webhook không hợp lệ.');
        }

        // 2. Chỉ quan tâm sự kiện đổi trạng thái, và trạng thái có trong GhnStatusEnum
        $status = GhnStatusEnum::tryFrom($payload['Status'] ?? '');
        if ($payload['Type'] !== 'switch_status' || ! $status) {
            return ['success' => true, 'msg' => 'Bỏ qua sự kiện không theo dõi'];
        }

        $result = DB::transaction(function () use ($payload, $status) {
            // 3. Tìm và KHÓA vận đơn (≈ find_by_order_id_for_update → RspCode 01)
            $delivery = $this->deliveries->findByGhnCodeForUpdate($payload['OrderCode']);
            if (! $delivery) {
                return ['success' => false, 'msg' => 'Không tìm thấy vận đơn'];
            }

            // 4. Đã ở trạng thái cuối thì không đổi nữa (≈ "Order already confirmed" → RspCode 02)
            if ($delivery->statusEnum()?->isFinal()) {
                return ['success' => false, 'msg' => 'Vận đơn đã kết thúc'];
            }

            // 5. Ghi log; GHN gửi trùng thì bỏ qua
            $isNew = $this->logs->save($delivery, [
                'event' => DeliveryEventEnum::STATUS_CHANGED->value,
                'ghn_status' => $status->value,
                'message' => $payload['Reason'] ?? $status->label(),
                'happened_at' => Carbon::parse($payload['Time']),
            ]);
            if (! $isNew) {
                return ['success' => true, 'msg' => 'Đã ghi nhận trước đó'];
            }

            // 6. Cập nhật trạng thái (≈ payment.status = SUCCESS / FAILED)
            $this->deliveries->update($delivery, array_filter([
                'status' => $status->value,
                'shipper_name' => $payload['ShipperName'] ?? null,
                'shipper_phone' => $payload['ShipperPhone'] ?? null,
            ]));

            return ['success' => true, 'msg' => 'Đã cập nhật: '.$status->label(), 'order_id' => $delivery->order_id];
        });

        // 7. GHN giao xong → báo order-service chuyển đơn sang COMPLETED (sau khi commit, không giữ khóa lúc gọi mạng)
        if ($status === GhnStatusEnum::DELIVERED && isset($result['order_id'])) {
            $this->notifyOrderDelivered($result['order_id']);
        }
        unset($result['order_id']);

        return $result;
    }

    // POST {ORDER_SERVICE_URL}/api/internal/orders/delivery-status – lỗi thì ghi log, KHÔNG làm hỏng webhook (GHN sẽ không gửi lại)
    private function notifyOrderDelivered(string $orderId): void
    {
        try {
            \Illuminate\Support\Facades\Http::withToken((string) config('services.internal.token'))
                ->acceptJson()->timeout(5)
                ->post(rtrim((string) config('services.order.url'), '/').'/api/internal/orders/delivery-status', [
                    'order_id' => $orderId,
                    'delivery_status' => 'DELIVERED',
                ])->throw();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("[delivery] báo order-service đơn {$orderId} đã giao bị lỗi: {$e->getMessage()}");
        }
    }
}
