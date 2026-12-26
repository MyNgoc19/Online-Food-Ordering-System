<?php

namespace App\Models;

use App\Enums\GhnStatusEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;


class Delivery extends Model
{
    protected $fillable = [
        'order_id', 'ghn_order_code', 'status',
        'to_name', 'to_phone', 'to_address',
        'to_ward_code', 'to_ward_name', 'to_district_id', 'to_district_name', 'to_province_name',
        'cod_amount', 'fee', 'expected_delivery_time', 'shipper_name', 'shipper_phone',
    ];

    protected $casts = [
        'to_district_id' => 'integer',
        'cod_amount' => 'integer',
        'fee' => 'integer',
        'expected_delivery_time' => 'datetime',
    ];

    public function logs(): HasMany
    {
        return $this->hasMany(DeliveryLog::class)->orderBy('happened_at')->orderBy('id');
    }

    public function statusEnum(): ?GhnStatusEnum
    {
        return GhnStatusEnum::tryFrom($this->status);
    }
}
