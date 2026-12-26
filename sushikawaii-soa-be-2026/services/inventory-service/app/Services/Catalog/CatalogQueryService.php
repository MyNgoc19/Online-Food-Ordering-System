<?php

namespace App\Services\Catalog;

use App\Repositories\Contracts\CatalogRepositoryInterface;
use App\Repositories\Contracts\StockRepositoryInterface;
use Illuminate\Support\Collection;

// PHÍA ĐỌC (CQRS Query) – mặt hàng, nhà cung cấp, định mức
class CatalogQueryService
{
    public function __construct(
        private CatalogRepositoryInterface $catalog,
        private StockRepositoryInterface $stock,
    ) {}

    // Danh mục (có cache) + tồn dùng được + lượng quá hạn (luôn tính mới)
    public function items(array $filters): Collection
    {
        $stock = $this->stock->stockByItem();     // tồn dùng được (lô còn hạn)
        $expired = $this->stock->expiredByItem(); // nằm trong lô quá hạn, chờ xuất hủy
        $low = $this->stock->lowStockItems()->pluck('item_id')->all(); // cùng quy tắc báo động: dưới 5 hoặc <= min_stock

        return $this->catalog->items($filters)->map(fn ($item) => [
            ...$item->toArray(),
            'stock' => $stock[$item->id] ?? 0.0,
            'expired_stock' => $expired[$item->id] ?? 0.0,
            'is_low' => in_array($item->id, $low, true),
        ]);
    }

    public function suppliers(array $filters): Collection
    {
        return $this->catalog->suppliers($filters);
    }

    public function recipes(): array
    {
        return collect($this->catalog->allRecipes())
            ->map(fn ($items, $dishId) => ['dish_id' => (string) $dishId, 'items' => $items])->values()->all();
    }

    public function recipe(string $dishId): array
    {
        return ['dish_id' => $dishId, 'items' => $this->catalog->recipesOf([$dishId])[$dishId] ?? []];
    }
}