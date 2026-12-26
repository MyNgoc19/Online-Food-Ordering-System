<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// 1 dòng định mức: món dish_id cần quantity (đơn vị của item) nguyên liệu item_id cho 1 suất
class Recipe extends Model
{
    protected $fillable = ['dish_id', 'item_id', 'quantity'];

    protected $casts = ['dish_id' => 'string', 'item_id' => 'integer', 'quantity' => 'float'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
