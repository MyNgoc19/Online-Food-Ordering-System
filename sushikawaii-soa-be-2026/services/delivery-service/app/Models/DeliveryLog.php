<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;


class DeliveryLog extends Model
{
    protected $fillable = ['delivery_id', 'event', 'ghn_status', 'message', 'happened_at'];
    protected $casts = ['happened_at' => 'datetime'];
}
