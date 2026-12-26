<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Mỗi dòng = 1 lần đổi giá của 1 món
class DishPriceHistory extends Model
{
    protected $fillable = ['dish_id', 'old_price', 'new_price', 'changed_by', 'changed_by_role'];

    protected $casts = [
        'old_price' => 'integer',
        'new_price' => 'integer',
    ];

    public function dish(): BelongsTo
    {
        return $this->belongsTo(Dish::class);
    }
}
