<?php

namespace App\Repositories\Interfaces;

use App\Models\Payment;
use Illuminate\Database\Eloquent\Collection;

interface IPaymentRepository
{
    public function create(array $data): Payment;

    public function findById(string $id): ?Payment;

    public function findByIdForCustomer(string $id, string $customerId): ?Payment;

    public function findByTxnRef(string $txnRef): ?Payment;

    public function findByIdempotencyKey(string $key): ?Payment;

    public function getByOrderId(string $orderId): Collection;

    public function getByOrderIdForCustomer(string $orderId, string $customerId): Collection;

    public function findByTxnRefForUpdate(string $txnRef): ?Payment;

    public function findLatestByOrderIdForUpdate(string $orderId): ?Payment;

    public function update(Payment $payment, array $data): Payment;
}
