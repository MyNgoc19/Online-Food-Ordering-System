<?php

namespace App\Repositories\Eloquent;

use App\Models\Delivery;
use App\Repositories\Contracts\DeliveryRepositoryInterface;

class DeliveryRepository implements DeliveryRepositoryInterface
{
    public function findByOrderId(string $orderId): ?Delivery
    {
        return Delivery::with('logs')->where('order_id', $orderId)->first();
    }

    public function findByOrderIdForUpdate(string $orderId): ?Delivery
    {
        return Delivery::where('order_id', $orderId)->lockForUpdate()->first();
    }

    public function findByGhnCodeForUpdate(string $ghnOrderCode): ?Delivery
    {
        return Delivery::where('ghn_order_code', $ghnOrderCode)->lockForUpdate()->first();
    }

    public function create(array $data): Delivery
    {
        return Delivery::create($data);
    }

    public function update(Delivery $delivery, array $data): Delivery
    {
        $delivery->update($data);

        return $delivery;
    }

    public function paginate(array $filters): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        $statuses = array_filter(explode(',', $filters['status'] ?? ''));

        return Delivery::query()
            ->when($statuses, fn ($q) => $q->whereIn('status', $statuses))
            ->when($filters['q'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w
                ->whereLike('order_id', "%{$s}%")->orWhereLike('ghn_order_code', "%{$s}%")
                ->orWhereLike('to_name', "%{$s}%")->orWhereLike('to_phone', "%{$s}%")))
            ->latest()
            ->paginate($filters['per_page'] ?? 20);
    }
}
