<?php

namespace App\Repositories;

use App\Models\Payment;

interface PaymentRepositoryInterface
{
    public function create(array $data): Payment;
    public function findById(int $id): ?Payment;
    public function findByReference(string $reference): ?Payment;
    public function findByIdempotencyKey(string $key): ?Payment;
    public function getByOrderId(string $orderId);
    public function update(Payment $payment, array $data): Payment;
}
