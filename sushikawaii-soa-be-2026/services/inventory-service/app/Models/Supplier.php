<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Nhà cung cấp
class Supplier extends Model
{
    protected $fillable = ['code', 'name', 'phone', 'address', 'tax_code', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];
}
