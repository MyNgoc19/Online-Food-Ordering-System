<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Restaurant extends Model
{
    public const STATUSES = ['open', 'closed'];
    protected $attributes = ['status' => 'open'];
    protected $fillable = ['name', 'address', 'phone', 'opening_hours', 'description', 'status'];
}
