<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class Order extends Model
{
    use HasUuids;

    protected $table = 'orders';
    protected $fillable = [
        'id', // tạo sẵn id để gửi cho restaurant-service giữ suất TRƯỚC khi lưu đơn
        'order_code',
        'customer_id',
        'delivery_address',
        'recipient_name',
        'recipient_phone',
        'subtotal',
        'discount_amount',
        'coupon_code',
        'delivery_fee',
        'total_amount',
        'status',
        'inventory_status',
        'cancel_reason',
        'refund_status_snapshot',
        'refund_reference',
        'cancellation_requested_at',
        'note',
        'to_ward_code',      // địa chỉ GHN: mã phường
        'to_ward_name',
        'to_district_id',    // mã quận GHN
        'to_district_name',
        'to_province_name',
        'payment_expires_at', // quá hạn → tự hủy + trả suất
    ];

    protected $casts = [
        'subtotal' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'delivery_fee' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'cancellation_requested_at' => 'datetime',
        'payment_expires_at' => 'datetime',
        'to_district_id' => 'integer',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }
}