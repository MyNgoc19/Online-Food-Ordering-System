<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Phiếu giữ suất của 1 đơn hàng (RESERVED / RELEASED)
class StockReservation extends Model
{
    public const RESERVED = 'RESERVED';

    public const RELEASED = 'RELEASED';

    protected $fillable = ['order_id', 'items', 'status'];

    protected $casts = ['items' => 'array'];
}
