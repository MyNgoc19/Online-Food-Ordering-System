<?php

namespace App\Services;

use App\Enums\CouponRedemptionStatus;
use App\Enums\OrderStatus;
use App\Enums\RefundStatus;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\Order;
use App\Models\OrderAddress;
use App\Models\OrderCartItem;
use App\Repositories\Interfaces\IOrderRepository;
use App\Services\Clients\ServiceClient;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class OrderService
{
    public function __construct(
        private IOrderRepository $orderRepository,
        private ServiceClient $client,
        private CouponService $coupons,
    ) {}

    public function getCustomerOrders(string $customerId): LengthAwarePaginator
    {
        return $this->orderRepository->getByCustomer($customerId);
    }

    public function getCustomerOrder(string $customerId, string $orderId): Order
    {
        $order = $this->orderRepository->findByCustomer($customerId, $orderId);

        if (! $order) {
            throw new NotFoundHttpException('Order not found.');
        }

        return $order;
    }

    public function updateCustomerOrder(string $customerId, string $orderId, array $data): Order
    {
        $order = $this->getCustomerOrder($customerId, $orderId);

        if ($order->status !== OrderStatus::PendingPayment->value) {
            throw new ConflictHttpException(
                'Only orders awaiting payment can be updated.'
            );
        }

        $order->update($data);

        return $order->fresh('items');
    }

    public function synchronizeRefundResult(
        string $orderId,
        string $refundReference,
        RefundStatus $refundStatus
    ): Order {
        return DB::transaction(function () use (
            $orderId,
            $refundReference,
            $refundStatus
        ): Order {
            $order = Order::query()
                ->whereKey($orderId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($order->refund_reference !== $refundReference) {
                throw new ConflictHttpException(
                    'Refund reference does not match the order.'
                );
            }

            $order->refund_status_snapshot = $refundStatus->value;
            if ($refundStatus === RefundStatus::Succeeded) {
                $order->status = OrderStatus::Cancelled->value;
            }
            $order->save();

            return $order->fresh('items');
        });
    }

    public function getRefundStatus(string $customerId, string $orderId): array
    {
        $order = $this->getCustomerOrder($customerId, $orderId);

        if (! $order->refund_reference) {
            return [
                'order_id' => $order->id,
                'status' => $order->refund_status_snapshot,
                'refund' => null,
            ];
        }

        $result = $this->client->get('payment', '/api/internal/refunds/'.$order->refund_reference);
        $refundData = $result['data'] ?? null;

        if (
            ! is_array($refundData)
            || ($refundData['refund_ref'] ?? null) !== $order->refund_reference
            || ! is_string($refundData['status'] ?? null)
        ) {
            throw new RuntimeException(
                'Payment Service returned an invalid refund status.'
            );
        }

        $refundStatus = RefundStatus::tryFrom($refundData['status']);

        if (! $refundStatus) {
            throw new RuntimeException(
                'Payment Service returned an unknown refund status.'
            );
        }

        $order = $this->synchronizeRefundResult(
            $order->id,
            $order->refund_reference,
            $refundStatus
        );

        return [
            'order_id' => $order->id,
            'status' => $refundStatus->value,
            'refund' => $refundData,
        ];
    }

    public function updateOrderStatus(string $orderId, OrderStatus $nextStatus): Order
    {
        $order = $this->orderRepository->findById($orderId);
        if (! $order) {
            throw new NotFoundHttpException('Order not found.');
        }

        if ($nextStatus === OrderStatus::Cancelled) {
            // Hủy phải chạy bù trừ (hoàn tiền, trả suất...) → OrderSagaOrchestrator::cancelByRestaurant
            throw new ConflictHttpException('Use the saga cancellation flow to cancel an order.');
        }

        $currentStatus = OrderStatus::tryFrom($order->status);
        if (! in_array($nextStatus, $currentStatus?->allowedNextStatuses() ?? [], true)) {
            throw new ConflictHttpException('Invalid order status transition.');
        }

        if ($nextStatus === OrderStatus::Preparing && $order->inventory_status !== 'DEDUCTED') {
            throw new ConflictHttpException(
                'Cannot prepare an order before inventory deduction succeeds.'
            );
        }

        return $this->orderRepository->updateStatus($order, $nextStatus->value);
    }

    public function getCart(string $customerId): Collection
    {
        return OrderCartItem::query()
            ->where('customer_id', $customerId)
            ->get();
    }

    public function addCartItem(string $customerId, array $data): OrderCartItem
    {
        $menuItems = $this->getMenuItems([$data['menu_item_id']]);
        $menuItem = collect($menuItems)->firstWhere('id', $data['menu_item_id']);

        if (
            ! is_array($menuItem)
            || ($menuItem['is_available'] ?? false) !== true
            || ! isset($menuItem['name'], $menuItem['price'])
        ) {
            throw new ConflictHttpException('Menu item is unavailable.');
        }

        return OrderCartItem::query()->updateOrCreate(
            [
                'customer_id' => $customerId,
                'menu_item_id' => $data['menu_item_id'],
            ],
            [
                'name' => $menuItem['name'],
                'unit_price' => $this->normalizeMoney($menuItem['price'], 'Menu item price'),
                'quantity' => $data['quantity'],
            ]
        );
    }

    public function updateCartItem(string $customerId, string $itemId, int $quantity): OrderCartItem
    {
        $item = OrderCartItem::query()
            ->where('customer_id', $customerId)
            ->findOrFail($itemId);
        $item->update(['quantity' => $quantity]);

        return $item->fresh();
    }

    public function deleteCartItem(string $customerId, string $itemId): void
    {
        OrderCartItem::query()
            ->where('customer_id', $customerId)
            ->findOrFail($itemId)
            ->delete();
    }

    public function getAddresses(string $customerId): Collection
    {
        return OrderAddress::query()
            ->where('customer_id', $customerId)
            ->get();
    }

    public function saveAddress(string $customerId, array $data): OrderAddress
    {
        return DB::transaction(function () use ($customerId, $data): OrderAddress {
            if ($data['is_default'] ?? false) {
                OrderAddress::query()
                    ->where('customer_id', $customerId)
                    ->update(['is_default' => false]);
            }

            return OrderAddress::query()->create($data + ['customer_id' => $customerId]);
        });
    }

    public function updateAddress(
        string $customerId,
        string $addressId,
        array $data
    ): OrderAddress {
        return DB::transaction(function () use ($customerId, $addressId, $data): OrderAddress {
            $address = OrderAddress::query()
                ->where('customer_id', $customerId)
                ->findOrFail($addressId);

            if ($data['is_default'] ?? false) {
                OrderAddress::query()
                    ->where('customer_id', $customerId)
                    ->update(['is_default' => false]);
            }

            $address->update($data);

            return $address->fresh();
        });
    }

    public function deleteAddress(string $customerId, string $addressId): void
    {
        OrderAddress::query()
            ->where('customer_id', $customerId)
            ->findOrFail($addressId)
            ->delete();
    }

    public function previewCoupon(
        string $code,
        array $items,
        string $customerId
    ): array {
        $menuItemIds = array_column($items, 'menu_item_id');
        $menuItems = collect($this->getMenuItems($menuItemIds))->keyBy('id');

        if ($menuItems->count() !== count($menuItemIds)) {
            throw new ConflictHttpException(
                'One or more menu items do not exist.'
            );
        }

        $subtotal = '0.00';

        foreach ($items as $item) {
            $menuItem = $menuItems->get($item['menu_item_id']);

            if (
                ! $menuItem
                || ! isset($menuItem['price'], $menuItem['is_available'])
                || $menuItem['is_available'] !== true
            ) {
                throw new ConflictHttpException(
                    'One or more menu items are unavailable.'
                );
            }

            $unitPrice = $this->normalizeMoney(
                $menuItem['price'],
                'Menu item price'
            );
            $lineTotal = bcmul(
                $unitPrice,
                (string) $item['quantity'],
                2
            );
            $subtotal = bcadd($subtotal, $lineTotal, 2);
        }

        $coupon = $this->coupons->findAvailable(
            $code,
            $subtotal,
            $customerId
        );

        return [
            'code' => $coupon->code,
            'discount_amount' => $this->coupons->discount($coupon, $subtotal),
        ];
    }

    private function normalizeMoney(mixed $value, string $fieldName): string
    {
        $value = (string) $value;

        if (! preg_match('/^\d{1,10}(\.\d{1,2})?$/', $value)) {
            throw new RuntimeException(
                $fieldName.' is invalid.'
            );
        }

        if (! function_exists('bcadd')) {
            throw new RuntimeException(
                'The PHP BCMath extension is not installed or enabled.'
            );
        }

        return bcadd($value, '0', 2);
    }

    // Gọi Restaurant Service: tên / giá / còn bán của các món
    private function getMenuItems(array $menuItemIds): array
    {
        $result = $this->client->post('restaurant', '/internal/dishes/lookup', [
            'ids' => array_values(array_unique(array_map('intval', $menuItemIds))),
        ], 5);

        if (! is_array($result['data'] ?? null)) {
            throw new RuntimeException('Restaurant Service returned an invalid menu item list.');
        }

        return $result['data'];
    }

    // Gọi Delivery Sevice
    public function markOrderPreparing(string $orderId): Order
    {
        return DB::transaction(function () use ($orderId) {
            $order = Order::query()
                ->whereKey($orderId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($order->status !== OrderStatus::Confirmed->value) {
                throw new RuntimeException(
                    'Only CONFIRMED orders can be moved to PREPARING.'
                );
            }

            if ($order->inventory_status !== 'DEDUCTED') {
                throw new RuntimeException(
                    'Cannot start preparing because inventory has not been deducted successfully.'
                );
            }

            $order->status = OrderStatus::Preparing->value;
            $order->save();

            return $order->load('items');
        });
    }

    // Gọi Delivery Service: bếp nấu xong → tạo vận đơn GHN (delivery-service chống tạo trùng theo order_id)
    private function createDelivery(Order $order): array
    {
        $order->loadMissing('items');

        return $this->client->post('delivery', '/internal/deliveries', [
            'order_id' => $order->id,
            'to_name' => $order->recipient_name,
            'to_phone' => $order->recipient_phone,
            'to_address' => $order->delivery_address,
            'to_ward_code' => $order->to_ward_code,
            'to_ward_name' => $order->to_ward_name,
            'to_district_id' => $order->to_district_id,
            'to_district_name' => $order->to_district_name,
            'to_province_name' => $order->to_province_name,
            'cod_amount' => 0, // khách đã trả qua VNPAY
            'items' => $order->items->map(fn ($item) => [
                'name' => $item->item_name_snapshot ?? $item->item_name,
                'quantity' => $item->quantity,
                'price' => (int) $item->unit_price,
            ])->values()->all(),
        ], 15);
    }

    public function markOrderReady(string $orderId): array
    {
        $order = DB::transaction(function () use ($orderId) {
            $order = Order::query()
                ->whereKey($orderId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($order->status === OrderStatus::Preparing->value) {
                $order->status = OrderStatus::Ready->value;
                $order->save();
            } elseif ($order->status !== OrderStatus::Ready->value) {
                throw new ConflictHttpException('Only PREPARING orders can be moved to READY.');
            }

            return $order->load('items');
        });

        $delivery = $this->createDelivery($order);

        return [
            'order' => $order,
            'delivery' => $delivery,
        ];
    }

    public function retryDelivery(string $orderId): array
    {
        $order = Order::query()->with('items')->findOrFail($orderId);

        if ($order->status !== OrderStatus::Ready->value) {
            throw new ConflictHttpException('Only READY orders can have their shipment recreated.');
        }

        return $this->createDelivery($order);
    }

    public function handleDeliveryStatus(array $data): Order
    {
        $orderId = $data['order_id'] ?? null;
        $deliveryStatus = strtoupper(
            (string) ($data['delivery_status'] ?? '')
        );

        if (! $orderId || $deliveryStatus === '') {
            throw new RuntimeException(
                'Delivery status information is invalid.'
            );
        }

        return DB::transaction(function () use (
            $orderId,
            $deliveryStatus
        ) {
            $order = Order::query()
                ->whereKey($orderId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($deliveryStatus === 'DELIVERED') {
                if ($order->status === OrderStatus::Ready->value) {
                    $order->status = OrderStatus::Completed->value;
                    $order->save();
                } elseif ($order->status !== OrderStatus::Completed->value) {
                    throw new ConflictHttpException('Cannot complete the order in its current status.');
                }
            }

            return $order;
        });
    }

    // ===================== MÀN HÌNH NHÂN VIÊN =====================

    public function listForStaff(array $filters): LengthAwarePaginator
    {
        $statuses = array_filter(explode(',', strtoupper($filters['status'] ?? '')));

        return Order::query()
            ->with('items')
            ->when($statuses, fn ($q) => $q->whereIn('status', $statuses))
            ->when($filters['q'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w
                ->whereLike('order_code', "%{$s}%")
                ->orWhereLike('recipient_name', "%{$s}%")
                ->orWhereLike('recipient_phone', "%{$s}%")))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', Carbon::parse($d)->startOfDay()))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->where('created_at', '<=', Carbon::parse($d)->endOfDay()))
            ->latest()
            ->paginate($filters['per_page'] ?? 20);
    }

    public function findForStaff(string $orderId): Order
    {
        return Order::query()->with('items')->findOrFail($orderId);
    }

    /**
     * Báo cáo cho quản lý trong khoảng [from, to]:
     *   doanh thu (đơn đã thanh toán, không tính đơn hủy), số đơn theo trạng thái,
     *   doanh thu theo ngày, món bán chạy, đơn cần xử lý (trừ kho lỗi, chờ hoàn tiền)
     */
    public function stats(string $from, string $to): array
    {
        $start = Carbon::parse($from)->startOfDay();
        $end = Carbon::parse($to)->endOfDay();
        $inRange = fn () => Order::query()->whereBetween('created_at', [$start, $end]);
        $paid = OrderStatus::paymentConfirmedValues(); // CONFIRMED, PREPARING, READY, COMPLETED

        $byStatus = $inRange()->groupBy('status')->selectRaw('status, COUNT(*) AS total')->pluck('total', 'status')
            ->map(fn ($v) => (int) $v)->all();

        $revenue = (float) $inRange()->whereIn('status', $paid)->sum('total_amount');
        $paidCount = (int) $inRange()->whereIn('status', $paid)->count();

        $daily = $inRange()->whereIn('status', $paid)
            ->selectRaw('DATE(created_at) AS day, COUNT(*) AS orders, SUM(total_amount) AS revenue')
            ->groupByRaw('DATE(created_at)')->orderBy('day')->get()
            ->map(fn ($r) => ['day' => (string) $r->day, 'orders' => (int) $r->orders, 'revenue' => (float) $r->revenue]);

        $topDishes = DB::table('order_items as i')
            ->join('orders as o', 'o.id', '=', 'i.order_id')
            ->whereBetween('o.created_at', [$start, $end])
            ->whereIn('o.status', $paid)
            ->groupBy('i.menu_item_id')
            ->selectRaw('i.menu_item_id, MAX(COALESCE(i.item_name_snapshot, i.item_name)) AS name, SUM(i.quantity) AS quantity, SUM(i.line_total) AS revenue')
            ->orderByDesc('quantity')->limit(10)->get()
            ->map(fn ($r) => ['menu_item_id' => (int) $r->menu_item_id, 'name' => $r->name, 'quantity' => (int) $r->quantity, 'revenue' => (float) $r->revenue]);

        return [
            'from' => $start->toDateString(),
            'to' => $end->toDateString(),
            'revenue' => $revenue,
            'paid_orders' => $paidCount,
            'average_order_value' => $paidCount ? round($revenue / $paidCount) : 0,
            'total_orders' => array_sum($byStatus),
            'by_status' => $byStatus,
            'cancelled' => $byStatus[OrderStatus::Cancelled->value] ?? 0,
            'daily' => $daily,
            'top_dishes' => $topDishes,
            // Việc cần xử lý ngay (không lọc theo ngày)
            'needs_attention' => [
                'inventory_failed' => Order::query()->where('status', OrderStatus::Confirmed->value)->where('inventory_status', 'FAILED')->count(),
                'refund_pending' => Order::query()->where('status', OrderStatus::Cancelled->value)
                    ->whereIn('refund_status_snapshot', ['REQUESTED', 'PROCESSING', 'FAILED', 'MANUAL_REVIEW', 'UNSUPPORTED'])->count(),
                'waiting_kitchen' => Order::query()->where('status', OrderStatus::Confirmed->value)->count(),
                'cooking' => Order::query()->where('status', OrderStatus::Preparing->value)->count(),
                'delivering' => Order::query()->where('status', OrderStatus::Ready->value)->count(),
            ],
        ];
    }
}
