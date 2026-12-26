<?php

namespace App\Models;

use App\Enums\RefundStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RefundRequest extends Model
{
    use HasUuids;

    protected $fillable = [
        'payment_id',
        'order_id',
        'refund_ref',
        'idempotency_key',
        'amount',
        'reason',
        'status',
        'provider_refund_id',
        'provider_response_code',
        'requested_at',
        'processed_at',
        'raw_response_json',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'status' => RefundStatus::class,
            'requested_at' => 'datetime',
            'processed_at' => 'datetime',
            'raw_response_json' => 'array',
        ];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
