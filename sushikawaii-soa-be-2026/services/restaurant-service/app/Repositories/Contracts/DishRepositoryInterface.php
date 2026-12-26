<?php

namespace App\Repositories\Contracts;

use App\Models\Dish;
use App\Models\StockReservation;
use Illuminate\Database\Eloquent\Collection;

/**
 * HỢP ĐỒNG cho kho món ăn. Ai dùng chỉ biết interface này, không biết bên dưới là DB hay Redis.
 * Có 2 lớp cùng implements:
 *   - Eloquent\DishRepository : đọc / ghi thẳng PostgreSQL
 *   - Cache\DishCacheRepository: bọc ngoài, SELECT thì lấy từ Redis, ghi thì xóa cache
 */
interface DishRepositoryInterface
{
    // ĐỌC
    public function search(array $filters, bool $withHidden): Collection;

    public function findMany(array $ids): Collection;

    public function priceHistories(Dish $dish): Collection;

    // GHI
    public function create(array $data): Dish;

    public function update(Dish $dish, array $data): Dish;

    public function delete(Dish $dish): void;

    public function reserveStock(int $id, int $qty): bool;

    public function releaseStock(int $id, int $qty): void;

    // Phiếu giữ suất theo đơn (khóa dòng – gọi trong transaction)
    public function lockReservation(string $orderId): ?StockReservation;

    public function saveReservation(string $orderId, array $items, string $status): StockReservation;
}
