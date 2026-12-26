<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentResultStatus;
use App\Enums\RefundStatus;
use App\Models\Order;
use App\Models\OrderCartItem;
use App\Repositories\Interfaces\IOrderRepository;
use App\Services\Clients\ServiceClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Throwable;

/**
 * LUỒNG ĐẶT HÀNG – gọi lần lượt các service khác (không dùng Saga):
 *
 *   ĐẶT HÀNG:   giữ suất (restaurant) ─▶ lưu đơn ─▶ tạo link VNPAY (payment)
 *   VNPAY OK:   CONFIRMED ─▶ trừ nguyên liệu (inventory). Lỗi → inventory_status = FAILED, quản lý bấm "Trừ kho lại"
 *   HỦY ĐƠN:    trả suất (+ hoàn tiền nếu đã trả)
 *
 * Bước nào lỗi thì dọn những gì đã làm NGAY trong request đó (vd tạo link VNPAY lỗi → hủy đơn + trả suất).
 * Mọi lời gọi kèm order_id → service kia gọi lại nhiều lần vẫn an toàn.
 */
class OrderFlowService
{
    public const PAYMENT_TTL_MINUTES = 15; // quá hạn chưa trả tiền → hủy, trả suất

    public function __construct(
        private ServiceClient $client,
        private CouponService $coupons,
        private IOrderRepository $orders,
    ) {}

    // =====================================================================
    // 1. KHÁCH ĐẶT HÀNG
    // =====================================================================

    public function placeOrder(array $data, string $customerId): array
    {
        $items = $this->orderLines($data, $customerId);
        $portions = array_sum(array_column($items, 'quantity'));

        // Phí ship – chỉ đọc, chưa có gì phải bù trừ
        $deliveryFee = $this->money($this->client->post('delivery', '/api/deliveries/fee', [
            'to_district_id' => $data['to_district_id'],
            'to_ward_code' => $data['to_ward_code'],
            'portions' => $portions,
        ])['data']['fee'] ?? null);

        $orderId = (string) Str::uuid();

        // ----- 1. GIỮ SUẤT (restaurant-service, khóa bi quan từng món) -----
        try {
            $reserved = $this->client->post('restaurant', '/internal/dishes/reserve', [
                'order_id' => $orderId,
                'items' => array_map(fn ($i) => ['id' => $i['menu_item_id'], 'qty' => $i['quantity']], $items),
            ]);
        } catch (\DomainException $e) {
            // Hết suất / đóng cửa: restaurant từ chối CẢ ĐƠN (all-or-nothing) → chưa giữ gì cả
            throw new ConflictHttpException($e->getMessage());
        } catch (ServiceUnavailableHttpException $e) {
            // Timeout: KHÔNG BIẾT restaurant đã giữ suất chưa → trả suất cho chắc (release cũng chặn request giữ suất đến trễ)
            $this->releaseStock($orderId);
            throw $e;
        }

        // ----- 2. LƯU ĐƠN (transaction cục bộ của order-service) -----
        try {
            $order = $this->createOrderRecord($orderId, $data, $customerId, $items, $reserved['data'] ?? [], $deliveryFee);
        } catch (Throwable $e) {
            $this->releaseStock($orderId); // lưu đơn lỗi → trả suất đã giữ
            throw $e;
        }

        // ----- 3. TẠO THANH TOÁN VNPAY (payment-service) -----
        try {
            $payment = $this->createPayment($order);
        } catch (Throwable $e) {
            $this->cancelUnpaid($order->id, 'Không tạo được thanh toán.'); // hủy đơn + trả suất
            throw $e;
        }

        return ['order' => $order->fresh('items'), 'payment' => $payment];
    }

    // Khách bấm "Thanh toán lại" khi link VNPAY cũ lỗi (cùng Idempotency-Key → payment-service trả lại link cũ nếu còn)
    public function retryPayment(string $orderId): array
    {
        $order = Order::query()->with('items')->findOrFail($orderId);

        if ($order->status !== OrderStatus::PendingPayment->value) {
            throw new ConflictHttpException('Chỉ đơn đang chờ thanh toán mới tạo lại thanh toán được.');
        }

        return ['order' => $order, 'payment' => $this->createPayment($order)];
    }

    // =====================================================================
    // 2. PAYMENT-SERVICE BÁO KẾT QUẢ VNPAY (IPN / return)
    //    Luôn trả 2xx cho mọi trường hợp nghiệp vụ, để payment-service / VNPAY không gửi lại mãi.
    // =====================================================================

    public function onPaymentResult(array $data): array
    {
        $status = PaymentResultStatus::from(strtoupper($data['payment_status']));
        $amount = $this->money($data['amount']);

        // Khóa đơn trong lúc đổi trạng thái; gọi service khác SAU khi commit (không giữ khóa lúc chờ mạng)
        [$order, $after, $message] = DB::transaction(function () use ($data, $status, $amount) {
            $order = Order::query()->whereKey($data['order_id'])->lockForUpdate()->firstOrFail();

            if (bccomp($amount, (string) $order->total_amount, 2) !== 0) {
                throw new ConflictHttpException('Số tiền thanh toán không khớp đơn hàng.');
            }

            $current = OrderStatus::from($order->status);

            if ($status === PaymentResultStatus::Failed) {
                if ($current !== OrderStatus::PendingPayment) {
                    return [$order, [], 'Đơn không còn chờ thanh toán – bỏ qua kết quả thất bại.'];
                }
                $this->markCancelled($order, 'Thanh toán thất bại.');

                return [$order, ['release'], 'Thanh toán thất bại – đã hủy đơn và trả suất.'];
            }

            // PAID
            return match ($current) {
                OrderStatus::PendingPayment => $this->confirmPaid($order),
                // Tiền về TRỄ: đơn đã quá hạn / khách đã hủy, suất đã trả → hoàn tiền cho khách
                OrderStatus::Cancelled => [$order, ['refund'], 'Đơn đã hủy trước khi nhận được tiền – đang hoàn tiền.'],
                // Đã xác nhận rồi (payment-service gửi lại) → chỉ đảm bảo đã trừ nguyên liệu
                default => [$order, $order->inventory_status === 'DEDUCTED' ? [] : ['deduct'], 'Đơn đã được xác nhận trước đó.'],
            };
        });

        $this->run($order->id, $after);

        return ['order' => $order->fresh('items'), 'message' => $message];
    }

    // =====================================================================
    // 3. HỦY ĐƠN
    // =====================================================================

    // Khách hủy – chỉ khi bếp chưa nấu
    public function cancelByCustomer(string $customerId, string $orderId, ?string $reason): array
    {
        [$order, $after] = DB::transaction(function () use ($customerId, $orderId, $reason) {
            $order = Order::query()->where('customer_id', $customerId)->whereKey($orderId)->lockForUpdate()->firstOrFail();

            return match (OrderStatus::from($order->status)) {
                OrderStatus::Cancelled => [$order, []], // hủy rồi → gọi lại an toàn
                // Chưa trả tiền → chỉ trả suất. (Nếu tiền về trễ, onPaymentResult sẽ hoàn tiền)
                OrderStatus::PendingPayment => [$this->markCancelled($order, $reason), ['release']],
                // Đã trả tiền, bếp chưa nấu → hoàn tiền + trả suất
                OrderStatus::Confirmed => [$this->markCancelled($order, $reason, true), ['refund', 'release']],
                default => throw new ConflictHttpException('Đơn đang được chuẩn bị, không thể hủy.'),
            };
        });

        $this->run($order->id, $after);

        return ['order' => $order->fresh('items')];
    }

    // Quản lý hủy (hết nguyên liệu thật, sự cố bếp...) – được hủy cả khi đang nấu
    public function cancelByRestaurant(string $orderId, ?string $reason): array
    {
        [$order, $after] = DB::transaction(function () use ($orderId, $reason) {
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();
            $reason = $reason ?: 'Nhà hàng hủy đơn.';

            return match (OrderStatus::from($order->status)) {
                OrderStatus::Cancelled => [$order, []],
                OrderStatus::PendingPayment => [$this->markCancelled($order, $reason), ['release']],
                OrderStatus::Confirmed, OrderStatus::Preparing => [$this->markCancelled($order, $reason, true), ['refund', 'release']],
                default => throw new ConflictHttpException('Đơn đã nấu xong / đang giao, không hủy được.'),
            };
        });

        $this->run($order->id, $after);

        return ['order' => $order->fresh('items')];
    }

    // =====================================================================
    // 4. TRỪ KHO LẠI + HẾT HẠN THANH TOÁN
    // =====================================================================

    // Quản lý bấm "Trừ kho lại" khi lần trừ sau thanh toán bị lỗi (inventory_status = FAILED)
    public function retryInventory(string $orderId): Order
    {
        $order = Order::query()->findOrFail($orderId);

        if ($order->status !== OrderStatus::Confirmed->value) {
            throw new ConflictHttpException('Chỉ đơn đã xác nhận mới trừ kho lại được.');
        }
        if ($order->inventory_status !== 'DEDUCTED') {
            $this->deductInventory($orderId); // lỗi → ném ra cho quản lý thấy lý do
        }

        return $order->fresh('items');
    }

    // Lệnh "orders:expire-unpaid" (mỗi phút): đơn quá hạn thanh toán → hủy + trả suất
    public function expireUnpaid(): int
    {
        $ids = Order::query()
            ->where('status', OrderStatus::PendingPayment->value)
            ->where('payment_expires_at', '<', now())
            ->pluck('id');

        return $ids->filter(fn ($id) => $this->cancelUnpaid($id, 'Quá hạn thanh toán.'))->count();
    }

    /**
     * Gọi lần lượt các việc sau khi đổi trạng thái đơn. Lỗi không làm hỏng request
     * (đơn đã đổi trạng thái rồi) – ghi log để xử lý tay; riêng trừ kho lỗi thì đánh dấu FAILED.
     */
    private function run(string $orderId, array $actions): void
    {
        foreach ($actions as $action) {
            try {
                match ($action) {
                    'release' => $this->releaseStock($orderId),
                    'refund' => $this->refund($orderId),
                    'deduct' => $this->deductInventory($orderId),
                };
            } catch (Throwable $e) {
                if ($action === 'deduct') {
                    Order::query()->whereKey($orderId)->update(['inventory_status' => 'FAILED']);
                }
                Log::error("[order] {$action} lỗi cho đơn {$orderId}: {$e->getMessage()}");
            }
        }
    }

    private function releaseStock(string $orderId): void
    {
        try {
            $this->client->post('restaurant', '/internal/dishes/release', ['order_id' => $orderId]);
        } catch (Throwable $e) {
            Log::error("[order] trả suất lỗi cho đơn {$orderId}: {$e->getMessage()}"); // không chặn việc hủy đơn
        }
    }

    // =====================================================================
    // CÁC BƯỚC CỤ THỂ
    // =====================================================================

    private function createOrderRecord(string $orderId, array $data, string $customerId, array $items, array $reservedDishes, string $deliveryFee): Order
    {
        // Giá / tên lấy từ CHÍNH kết quả giữ suất (restaurant khóa dòng khi trả) → không lệch với lúc giữ suất
        $dishes = collect($reservedDishes)->keyBy('id');

        return DB::transaction(function () use ($orderId, $data, $customerId, $items, $dishes, $deliveryFee) {
            $subtotal = '0.00';
            $lines = [];
            foreach ($items as $item) {
                $dish = $dishes->get($item['menu_item_id']) ?? throw new RuntimeException('Restaurant Service không trả về món #'.$item['menu_item_id']);
                $price = $this->money($dish['price']);
                $lineTotal = bcmul($price, (string) $item['quantity'], 2);
                $subtotal = bcadd($subtotal, $lineTotal, 2);
                $lines[] = [
                    'menu_item_id' => $dish['id'],
                    'item_name' => $dish['name'],
                    'item_name_snapshot' => $dish['name'],
                    'unit_price' => $price,
                    'quantity' => $item['quantity'],
                    'line_total' => $lineTotal,
                ];
            }

            $coupon = null;
            $discount = '0.00';
            if (trim((string) ($data['coupon_code'] ?? '')) !== '') {
                $coupon = $this->coupons->findAvailable($data['coupon_code'], $subtotal, $customerId, true);
                $discount = $this->coupons->discount($coupon, $subtotal);
            }

            $order = $this->orders->create([
                'id' => $orderId,
                'order_code' => 'SK-'.strtoupper(Str::random(10)),
                'customer_id' => $customerId,
                'delivery_address' => $data['delivery_address'],
                'to_ward_code' => $data['to_ward_code'],
                'to_ward_name' => $data['to_ward_name'],
                'to_district_id' => $data['to_district_id'],
                'to_district_name' => $data['to_district_name'],
                'to_province_name' => $data['to_province_name'],
                'recipient_name' => $data['recipient_name'],
                'recipient_phone' => $data['recipient_phone'],
                'subtotal' => $subtotal,
                'delivery_fee' => $deliveryFee,
                'discount_amount' => $discount,
                'coupon_code' => $coupon?->code,
                'total_amount' => bcsub(bcadd($subtotal, $deliveryFee, 2), $discount, 2),
                'status' => OrderStatus::PendingPayment->value,
                'inventory_status' => 'PENDING',
                'payment_expires_at' => now()->addMinutes(self::PAYMENT_TTL_MINUTES),
                'note' => $data['note'] ?? null,
            ]);

            foreach ($lines as $line) {
                $order->items()->create($line);
            }
            if ($coupon) {
                $this->coupons->reserve($coupon, $order->id, $customerId, $discount);
            }

            OrderCartItem::query()->where('customer_id', $customerId)
                ->whereIn('menu_item_id', array_column($lines, 'menu_item_id'))->delete();

            return $order;
        });
    }

    private function createPayment(Order $order): array
    {
        $result = $this->client->post('payment', '/api/internal/payments', [
            'order_id' => $order->id,
            'order_code' => $order->order_code,
            'customer_id' => $order->customer_id,
            'amount' => (string) $order->total_amount,
        ], 10, 'payment-'.$order->id);

        $payment = $result['data'] ?? $result;
        if (empty($payment['payment_url'])) {
            throw new RuntimeException('Payment Service không trả về payment_url.');
        }

        return $payment;
    }

    private function confirmPaid(Order $order): array
    {
        $order->update(['status' => OrderStatus::Confirmed->value]);
        $this->coupons->apply($order->id);

        return [$order, ['deduct'], 'Thanh toán thành công – đơn đã được xác nhận.'];
    }

    // Hủy đơn chưa trả tiền + trả suất (dùng khi quá hạn / tạo thanh toán lỗi)
    private function cancelUnpaid(string $orderId, string $reason): bool
    {
        $cancelled = DB::transaction(function () use ($orderId, $reason) {
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->first();
            if ($order?->status !== OrderStatus::PendingPayment->value) {
                return false; // vừa được thanh toán / đã hủy trong lúc chờ khóa
            }
            $this->markCancelled($order, $reason);

            return true;
        });

        if ($cancelled) {
            $this->releaseStock($orderId);
        }

        return $cancelled;
    }

    private function markCancelled(Order $order, ?string $reason, bool $needsRefund = false): Order
    {
        $this->coupons->release($order->id);
        $order->update(array_filter([
            'status' => OrderStatus::Cancelled->value,
            'cancel_reason' => $reason,
            'cancellation_requested_at' => now(),
            'refund_status_snapshot' => $needsRefund ? RefundStatus::Requested->value : null,
        ], fn ($v) => $v !== null));

        return $order;
    }

    // Trừ nguyên liệu theo định mức (inventory-service: POST /api/v1/internal/inventory/deduct)
    private function deductInventory(string $orderId): void
    {
        $order = Order::query()->with('items')->findOrFail($orderId);

        $result = $this->client->post('inventory', '/api/v1/internal/inventory/deduct', [
            'order_id' => $order->id,
            'items' => $order->items->map(fn ($i) => ['menu_item_id' => (string) $i->menu_item_id, 'quantity' => $i->quantity])->values()->all(),
        ], 10, 'inventory-'.$order->id);

        if (($result['status'] ?? null) !== 'SUCCESS') {
            throw new RuntimeException($result['msg'] ?? 'Inventory deduction was not successful.');
        }
        $order->update(['inventory_status' => 'DEDUCTED']);
    }

    // Hoàn tiền – payment-service chống trùng bằng Idempotency-Key
    private function refund(string $orderId): void
    {
        $order = Order::query()->findOrFail($orderId);

        $result = $this->client->post('payment', '/api/internal/refunds', [
            'order_id' => $orderId,
            'reason' => 'Hủy đơn '.$order->order_code.($order->cancel_reason ? '. '.$order->cancel_reason : ''),
        ], 20, 'order-refund-'.$orderId);

        $refund = $result['data'] ?? [];
        $order->update([
            'refund_reference' => $refund['refund_ref'] ?? $order->refund_reference,
            'refund_status_snapshot' => $refund['status'] ?? $order->refund_status_snapshot,
        ]);
    }

    // Dòng hàng: lấy từ request, không có thì lấy giỏ hàng
    private function orderLines(array $data, string $customerId): array
    {
        $items = $data['items'] ?? OrderCartItem::query()->where('customer_id', $customerId)->get()
            ->map(fn ($c) => ['menu_item_id' => (int) $c->menu_item_id, 'quantity' => (int) $c->quantity])->all();

        if (empty($items)) {
            throw new ConflictHttpException('Giỏ hàng đang trống.');
        }

        return array_map(fn ($i) => ['menu_item_id' => (int) $i['menu_item_id'], 'quantity' => (int) $i['quantity']], $items);
    }

    private function money(mixed $value): string
    {
        if (! is_numeric($value) || $value < 0) {
            throw new RuntimeException('Số tiền không hợp lệ.');
        }

        return bcadd((string) $value, '0', 2);
    }
}
