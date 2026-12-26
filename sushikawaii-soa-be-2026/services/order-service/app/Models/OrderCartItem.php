<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class OrderCartItem extends Model
{
    use HasUuids;
    protected $table = 'order_cart_items';
    protected $fillable = ['customer_id', 'menu_item_id', 'name', 'unit_price', 'quantity'];
    protected $casts = ['unit_price' => 'decimal:2'];
}
