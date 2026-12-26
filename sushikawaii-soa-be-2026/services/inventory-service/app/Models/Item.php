<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Mặt hàng (nguyên liệu). Tồn kho KHÔNG lưu ở đây – tính từ stock_movements
class Item extends Model
{
    protected $fillable = ['code', 'name', 'unit', 'min_stock', 'is_active'];

    protected $casts = ['min_stock' => 'float', 'is_active' => 'boolean'];

    public function lots(): HasMany
    {
        return $this->hasMany(Lot::class);
    }
}
