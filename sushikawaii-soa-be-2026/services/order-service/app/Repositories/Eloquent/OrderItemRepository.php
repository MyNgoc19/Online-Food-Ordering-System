<?php

namespace App\Repositories\Eloquent;

use App\Models\Order;
use App\Repositories\Interfaces\IOrderItemRepository;

class OrderItemRepository implements IOrderItemRepository
{
    public function createMany(Order $order, array $items): void
    {
        $order->items()->createMany($items);
    }
}
