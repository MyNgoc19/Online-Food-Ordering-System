<?php

namespace App\Repositories\Cache;

use App\Models\Item;
use App\Models\Supplier;
use App\Repositories\Contracts\CatalogRepositoryInterface;
use App\Repositories\Eloquent\CatalogRepository;
use Illuminate\Support\Collection;

/**
 * Danh mục mặt hàng / NCC / định mức ít đổi → đọc từ Redis.
 * Định mức được đọc MỖI LẦN bếp nấu món (trừ kho) → cache giúp không query lại liên tục.
 * Ghi bất kỳ thứ gì → write() tăng version → mọi cache danh mục hết hiệu lực.
 */
class CatalogCacheRepository extends CacheRepository implements CatalogRepositoryInterface
{
    public function __construct(private CatalogRepository $db) {}

    public function items(array $filters = []): Collection
    {
        return $this->remember('items', $filters, fn () => $this->db->items($filters));
    }

    public function findItem(int $id): ?Item
    {
        return $this->db->findItem($id); // tìm theo khóa chính đã rất nhanh, không cần cache
    }

    public function createItem(array $data): Item
    {
        return $this->write(fn () => $this->db->createItem($data));
    }

    public function updateItem(Item $item, array $data): Item
    {
        return $this->write(fn () => $this->db->updateItem($item, $data));
    }

    public function suppliers(array $filters = []): Collection
    {
        return $this->remember('suppliers', $filters, fn () => $this->db->suppliers($filters));
    }

    public function findSupplier(int $id): ?Supplier
    {
        return $this->db->findSupplier($id);
    }

    public function createSupplier(array $data): Supplier
    {
        return $this->write(fn () => $this->db->createSupplier($data));
    }

    public function updateSupplier(Supplier $supplier, array $data): Supplier
    {
        return $this->write(fn () => $this->db->updateSupplier($supplier, $data));
    }

    public function recipesOf(array $dishIds): array
    {
        $dishIds = array_map('strval', $dishIds);
        sort($dishIds); // [3,1] và [1,3] dùng chung 1 key

        return $this->remember('recipes', $dishIds, fn () => $this->db->recipesOf($dishIds));
    }

    public function allRecipes(): array
    {
        return $this->remember('recipes.all', [], fn () => $this->db->allRecipes());
    }

    public function replaceRecipe(string $dishId, array $rows): void
    {
        $this->write(fn () => $this->db->replaceRecipe($dishId, $rows));
    }
}
