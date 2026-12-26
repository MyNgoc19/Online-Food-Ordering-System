<?php

namespace App\Models;

use App\Enums\LotStatusEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// 1 lô nhập. remaining luôn = SUM(stock_movements.quantity của lô) – chỉ StockRepository được sửa
class Lot extends Model
{
    protected $fillable = [
        'lot_code', 'supplier_lot_code', 'item_id', 'supplier_id',
        'qty_in', 'remaining', 'unit_cost', 'received_at', 'expiry_at', 'status', 'created_by',
    ];

    protected $casts = [
        'item_id' => 'integer',
        'supplier_id' => 'integer',
        'qty_in' => 'float',
        'remaining' => 'float',
        'unit_cost' => 'float',
        'received_at' => 'datetime',
        'expiry_at' => 'datetime',
        'status' => LotStatusEnum::class,
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }
}
