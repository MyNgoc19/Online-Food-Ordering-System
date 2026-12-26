<?php

namespace App\Repositories\Eloquent;

use App\Models\Payment;
use App\Repositories\Interfaces\IPaymentRepository;
use Illuminate\Database\Eloquent\Collection;

class PaymentRepository implements IPaymentRepository
{
    public function create(array $data): Payment
    {
        return Payment::query()->create($data);
    }

    public function findById(string $id): ?Payment
    {
        return Payment::query()->find($id);
    }

    public function findByIdForCustomer(string $id, string $customerId): ?Payment
    {
        return Payment::query()
            ->where('customer_id', $customerId)
            ->find($id);
    }

    public function findByTxnRef(string $txnRef): ?Payment
    {
        return Payment::query()->where('txn_ref', $txnRef)->first();
    }

    public function findByTxnRefForUpdate(string $txnRef): ?Payment
    {
        return Payment::query()->where('txn_ref', $txnRef)
            ->lockForUpdate()
            ->first();
    }

    public function findLatestByOrderIdForUpdate(string $orderId): ?Payment
    {
        return Payment::query()
            ->where('order_id', $orderId)
            ->latest()
            ->lockForUpdate()
            ->first();
    }

    public function findByIdempotencyKey(string $key): ?Payment
    {
        return Payment::query()->where('idempotency_key', $key)->first();
    }

    public function getByOrderId(string $orderId): Collection
    {
        return Payment::query()->where('order_id', $orderId)
            ->orderByDesc('created_at')
            ->get();
    }

    public function getByOrderIdForCustomer(
        string $orderId,
        string $customerId
    ): Collection {
        return Payment::query()
            ->where('customer_id', $customerId)
            ->where('order_id', $orderId)
            ->orderByDesc('created_at')
            ->get();
    }

    public function update(Payment $payment, array $data): Payment
    {
        $payment->update($data);

        return $payment->refresh();
    }
}
