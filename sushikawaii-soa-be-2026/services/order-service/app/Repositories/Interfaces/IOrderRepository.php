<?php

namespace App\Repositories\Interfaces;

use App\Models\Order;

interface IOrderRepository
{
    public function create(array $data): Order;
    public function findById(string $id): ?Order;
    public function findByCustomer(string $customerId, string $orderId): ?Order;
    public function findByOrderCode(string $orderCode): ?Order;
    public function getByCustomer(string $customerId);
    public function updateStatus(Order $order, string $status): Order;
}
