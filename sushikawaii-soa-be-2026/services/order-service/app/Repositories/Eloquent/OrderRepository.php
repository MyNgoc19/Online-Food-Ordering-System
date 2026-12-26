<?php

namespace App\Repositories\Eloquent;

use App\Models\Order;
use App\Repositories\Interfaces\IOrderRepository;

class OrderRepository implements IOrderRepository
{
    public function create(array $data): Order
    {
        return Order::query()->create($data);
    }

    public function findById(string $id): ?Order
    {
        return Order::query()->with('items')->find($id);
    }

    public function findByCustomer(string $customerId, string $orderId): ?Order
    {
        return Order::query()
            ->with('items')
            ->where('customer_id', $customerId)
            ->find($orderId);
    }

    public function findByOrderCode(string $orderCode): ?Order
    {
        return Order::query()->with('items')
            ->where('order_code', $orderCode)
            ->first();
    }

    public function getByCustomer(string $customerId)
    {
        return Order::query()->with('items')
            ->where('customer_id', $customerId)
            ->latest()
            ->paginate(10);
    }

    public function updateStatus(
        Order $order,
        string $status
    ): Order {
        $order->update([
            'status' => $status,
        ]);

        return $order->fresh('items');
    }
}
