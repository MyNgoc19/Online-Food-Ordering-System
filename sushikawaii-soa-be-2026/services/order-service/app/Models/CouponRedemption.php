<?php

namespace App\Models;

use App\Enums\CouponRedemptionStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class CouponRedemption extends Model
{
    use HasUuids;

    protected $fillable = [
        'coupon_id',
        'order_id',
        'customer_id',
        'discount_amount',
        'status',
        'reserved_at',
        'applied_at',
        'released_at',
    ];

    protected function casts(): array
    {
        return [
            'discount_amount' => 'decimal:2',
            'status' => CouponRedemptionStatus::class,
            'reserved_at' => 'datetime',
            'applied_at' => 'datetime',
            'released_at' => 'datetime',
        ];
    }
}
