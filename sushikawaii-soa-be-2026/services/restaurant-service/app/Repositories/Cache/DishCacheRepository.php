<?php

namespace App\Repositories\Cache;

use App\Models\Dish;
use App\Models\StockReservation;
use App\Repositories\Contracts\DishRepositoryInterface;
use App\Repositories\Eloquent\DishRepository;
use Illuminate\Database\Eloquent\Collection;

// Bọc ngoài DishRepository: SELECT lấy từ Redis, ghi xong thì xóa cache
class DishCacheRepository extends CacheRepository implements DishRepositoryInterface
{
    public function __construct(private DishRepository $db) {}

    public function search(array $filters, bool $withHidden): Collection
    {
        return $this->remember('dishes.search', [$filters, $withHidden], fn () => $this->db->search($filters, $withHidden));
    }

    public function priceHistories(Dish $dish): Collection
    {
        return $this->remember('dishes.history', [$dish->id], fn () => $this->db->priceHistories($dish));
    }

    // Không cache: dùng khi vừa giữ suất / báo lỗi hết suất → cần số suất mới nhất
    public function findMany(array $ids): Collection
    {
        return $this->db->findMany($ids);
    }

    public function create(array $data): Dish
    {
        return $this->write(fn () => $this->db->create($data));
    }

    public function update(Dish $dish, array $data): Dish
    {
        return $this->write(fn () => $this->db->update($dish, $data));
    }

    public function delete(Dish $dish): void
    {
        $this->write(fn () => $this->db->delete($dish));
    }

    public function reserveStock(int $id, int $qty): bool
    {
        return $this->write(fn () => $this->db->reserveStock($id, $qty));
    }

    public function releaseStock(int $id, int $qty): void
    {
        $this->write(fn () => $this->db->releaseStock($id, $qty));
    }

    // Phiếu giữ suất: không cache (phải khóa dòng, đọc số mới nhất)
    public function lockReservation(string $orderId): ?StockReservation
    {
        return $this->db->lockReservation($orderId);
    }

    public function saveReservation(string $orderId, array $items, string $status): StockReservation
    {
        return $this->db->saveReservation($orderId, $items, $status);
    }
}
