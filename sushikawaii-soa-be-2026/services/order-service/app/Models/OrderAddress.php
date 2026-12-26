<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class OrderAddress extends Model
{
    use HasUuids;
    protected $table = 'order_addresses';
    protected $fillable = ['customer_id', 'label', 'recipient_name', 'recipient_phone', 'address', 'is_default'];
    protected $casts = ['is_default' => 'boolean'];
}
