<?php

namespace App\Models;

use App\Enums\MovementTypeEnum;
use Illuminate\Database\Eloquent\Model;

// 1 dòng sổ nhập / xuất. Chỉ thêm mới – không sửa, không xóa
class StockMovement extends Model
{
    const UPDATED_AT = null; // bảng không có updated_at

    protected $fillable = ['item_id', 'lot_id', 'type', 'quantity', 'order_id', 'count_id', 'reason', 'created_by'];

    protected $casts = [
        'item_id' => 'integer',
        'lot_id' => 'integer',
        'count_id' => 'integer',
        'type' => MovementTypeEnum::class,
        'quantity' => 'float',
        'created_at' => 'datetime',
    ];
}
