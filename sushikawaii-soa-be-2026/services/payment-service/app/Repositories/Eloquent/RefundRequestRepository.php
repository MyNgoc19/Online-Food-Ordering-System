<?php

namespace App\Repositories\Eloquent;

use App\Models\RefundRequest;
use App\Repositories\Interfaces\IRefundRequestRepository;
use Illuminate\Database\Eloquent\Collection;

class RefundRequestRepository implements IRefundRequestRepository
{
    public function create(array $data): RefundRequest
    {
        return RefundRequest::query()->create($data);
    }

    public function findByIdempotencyKey(string $key): ?RefundRequest
    {
        return RefundRequest::query()
            ->where('idempotency_key', $key)
            ->first();
    }

    public function findByIdempotencyKeyForUpdate(string $key): ?RefundRequest
    {
        return RefundRequest::query()
            ->where('idempotency_key', $key)
            ->lockForUpdate()
            ->first();
    }

    public function findByReference(string $refundRef): ?RefundRequest
    {
        return RefundRequest::query()
            ->where('refund_ref', $refundRef)
            ->first();
    }

    public function getByPaymentId(string $paymentId): Collection
    {
        return RefundRequest::query()
            ->where('payment_id', $paymentId)
            ->latest()
            ->get();
    }

    public function update(RefundRequest $refundRequest, array $data): RefundRequest
    {
        $refundRequest->update($data);

        return $refundRequest->refresh();
    }
}
