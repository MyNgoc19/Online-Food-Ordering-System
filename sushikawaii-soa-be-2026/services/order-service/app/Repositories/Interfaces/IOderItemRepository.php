<?php

namespace App\Repositories\Interfaces;

use App\Models\Order;

interface IOrderItemRepository
{
    public function createMany(Order $order, array $items): void;
}
