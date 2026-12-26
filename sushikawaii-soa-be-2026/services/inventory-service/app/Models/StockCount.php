<?php

namespace App\Models;

use App\Enums\CountTypeEnum;
use Illuminate\Database\Eloquent\Model;

// 1 lần kiểm kê (giữ số đếm gốc + người đếm)
class StockCount extends Model
{
    protected $fillable = [
        'count_type', 'shift_code', 'item_id', 'lot_id',
        'book_qty', 'counted_qty', 'counted_by', 'counted_at', 'note',
    ];

    protected $casts = [
        'count_type' => CountTypeEnum::class,
        'item_id' => 'integer',
        'lot_id' => 'integer',
        'book_qty' => 'float',
        'counted_qty' => 'float',
        'counted_at' => 'datetime',
    ];
}
