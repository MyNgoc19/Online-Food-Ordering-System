<?php

namespace App\Repositories\Eloquent;

use App\Models\Item;
use App\Models\Recipe;
use App\Models\Supplier;
use App\Repositories\Contracts\CatalogRepositoryInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CatalogRepository implements CatalogRepositoryInterface
{
    public function items(array $filters = []): Collection
    {
        return Item::query()
            ->when(isset($filters['active']), fn ($q) => $q->where('is_active', $filters['active']))
            ->when($filters['search'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w
                ->whereLike('name', "%{$s}%")->orWhereLike('code', "%{$s}%"))) // không phân biệt hoa thường
            ->orderBy('name')
            ->get();
    }

    public function findItem(int $id): ?Item
    {
        return Item::find($id);
    }

    public function createItem(array $data): Item
    {
        return Item::create($data);
    }

    public function updateItem(Item $item, array $data): Item
    {
        $item->update($data);

        return $item;
    }

    public function suppliers(array $filters = []): Collection
    {
        return Supplier::query()
            ->when(isset($filters['active']), fn ($q) => $q->where('is_active', $filters['active']))
            ->orderBy('name')
            ->get();
    }

    public function findSupplier(int $id): ?Supplier
    {
        return Supplier::find($id);
    }

    public function createSupplier(array $data): Supplier
    {
        return Supplier::create($data);
    }

    public function updateSupplier(Supplier $supplier, array $data): Supplier
    {
        $supplier->update($data);

        return $supplier;
    }

    public function recipesOf(array $dishIds): array
    {
        return Recipe::with('item:id,code,name,unit')
            ->whereIn('dish_id', $dishIds)
            ->orderBy('item_id')
            ->get()
            ->groupBy('dish_id')
            ->map(fn ($rows) => $rows->map(fn (Recipe $r) => [
                'item_id' => $r->item_id,
                'item_code' => $r->item->code,
                'item_name' => $r->item->name,
                'unit' => $r->item->unit,
                'quantity' => $r->quantity,
            ])->values()->all())
            ->all();
    }

    public function allRecipes(): array
    {
        return $this->recipesOf(Recipe::query()->distinct()->pluck('dish_id')->all());
    }

    public function replaceRecipe(string $dishId, array $rows): void
    {
        DB::transaction(function () use ($dishId, $rows) {
            Recipe::where('dish_id', $dishId)->delete();
            foreach ($rows as $row) {
                Recipe::create(['dish_id' => $dishId, 'item_id' => $row['item_id'], 'quantity' => $row['quantity']]);
            }
        });
    }
}
