<?php

namespace App\Repositories\Interfaces;

use App\Models\RefundRequest;
use Illuminate\Database\Eloquent\Collection;

interface IRefundRequestRepository
{
    public function create(array $data): RefundRequest;

    public function findByIdempotencyKey(string $key): ?RefundRequest;

    public function findByIdempotencyKeyForUpdate(string $key): ?RefundRequest;

    public function findByReference(string $refundRef): ?RefundRequest;

    public function getByPaymentId(string $paymentId): Collection;

    public function update(RefundRequest $refundRequest, array $data): RefundRequest;
}
