<?php

namespace App\Repositories\Contracts;

use App\Models\Item;
use App\Models\Supplier;
use Illuminate\Support\Collection;

/**
 * HỢP ĐỒNG danh mục (ít thay đổi → đọc qua cache):
 *   Eloquent\CatalogRepository    : đọc / ghi DB
 *   Cache\CatalogCacheRepository  : bọc ngoài, đọc từ Redis
 */
interface CatalogRepositoryInterface
{
    // ===== Mặt hàng =====
    public function items(array $filters = []): Collection;

    public function findItem(int $id): ?Item;

    public function createItem(array $data): Item;

    public function updateItem(Item $item, array $data): Item;

    // ===== Nhà cung cấp =====
    public function suppliers(array $filters = []): Collection;

    public function findSupplier(int $id): ?Supplier;

    public function createSupplier(array $data): Supplier;

    public function updateSupplier(Supplier $supplier, array $data): Supplier;

    // ===== Định mức =====
    // Định mức của nhiều món: [dish_id => [['item_id' => .., 'quantity' => ..], ...]]
    public function recipesOf(array $dishIds): array;

    // Định mức của MỌI món: [dish_id => [...]]
    public function allRecipes(): array;

    // Thay toàn bộ định mức của 1 món
    public function replaceRecipe(string $dishId, array $rows): void;
}
