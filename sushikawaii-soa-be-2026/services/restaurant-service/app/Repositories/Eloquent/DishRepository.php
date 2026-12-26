<?php

namespace App\Repositories\Eloquent;

use App\Models\Category;
use App\Models\Dish;
use App\Models\StockReservation;
use App\Repositories\Contracts\DishRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

// REPOSITORY (DB) – chỉ làm việc với bảng dishes (SELECT / INSERT / UPDATE / DELETE)
class DishRepository implements DishRepositoryInterface
{
    /**
     * Tìm kiếm + lọc món.
     * $filters: q (tên/mô tả, không dấu cũng được), category (slug hoặc id), featured, status
     * $withHidden = false → bỏ món ẩn và món thuộc danh mục đang ẩn
     */
    public function search(array $filters, bool $withHidden): Collection
    {
        return Dish::with('category')
            ->when($filters['q'] ?? null, fn ($query, $q) => $this->whereKeyword($query, $q))
            ->when($filters['category'] ?? null, fn ($query, $category) => $query->whereHas('category',
                fn ($c) => is_numeric($category) ? $c->where('id', $category) : $c->where('slug', $category)))
            ->when($filters['featured'] ?? false, fn ($query) => $query->where('is_featured', true))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when(! $withHidden, fn ($query) => $query
                ->where('status', '!=', 'hidden')
                ->whereHas('category', fn ($c) => $c->where('hidden', false)))
            // theo thứ tự danh mục, rồi theo tên món
            ->orderBy(Category::select('sort_order')->whereColumn('categories.id', 'dishes.category_id'))
            ->orderBy('name')
            ->get();
    }

    // Tìm theo tên / mô tả, không phân biệt hoa thường và dấu: "ca hoi" → "Sushi Cá Hồi"
    private function whereKeyword(Builder $query, string $keyword): void
    {
        $like = '%'.mb_strtolower(trim($keyword)).'%';

        $query->where(function (Builder $q) use ($like) {
            if (DB::getDriverName() === 'pgsql') {
                $q->whereRaw('unaccent(lower(name)) LIKE unaccent(?)', [$like])
                    ->orWhereRaw("unaccent(lower(coalesce(description, ''))) LIKE unaccent(?)", [$like]);
            } else {
                $q->whereLike('name', $like)->orWhereLike('description', $like); // sqlite khi chạy test
            }
        });
    }

    // Lấy nhiều món theo id (kèm danh mục), key = id
    public function findMany(array $ids): Collection
    {
        return Dish::with('category')->whereIn('id', $ids)->get()->keyBy('id');
    }

    public function create(array $data): Dish
    {
        return Dish::create($data)->load('category');
    }

    // Sửa các cột trong $data (dùng chung cho sửa thông tin, giá, trạng thái, số suất, ảnh)
    public function update(Dish $dish, array $data): Dish
    {
        $dish->update($data); // qua Eloquent → model events chạy: ghi lịch sử giá, tự đổi trạng thái theo số suất

        return $dish->load('category');
    }

    public function delete(Dish $dish): void
    {
        $dish->delete();
    }

    public function priceHistories(Dish $dish): Collection
    {
        return $dish->priceHistories()->get();
    }

    /**
     * GIỮ SUẤT – PESSIMISTIC LOCK. Phải gọi BÊN TRONG transaction (DishCommandService::reserve).
     *
     *   SELECT * FROM dishes WHERE id = ? FOR UPDATE
     *
     * - FOR UPDATE khóa ĐÚNG DÒNG món này (không khóa bảng) tới khi transaction COMMIT / ROLLBACK.
     * - 2 khách tranh suất cuối: A khóa được trước → kiểm tra → trừ suất → COMMIT.
     *   B phải ĐỨNG CHỜ ở câu SELECT, A xong mới đọc được → thấy stock đã = 0 → thua.
     * - Trả về true nếu giữ được, false nếu không đủ suất / không còn bán.
     */
    public function reserveStock(int $id, int $qty): bool
    {
        $dish = Dish::with('category')->whereKey($id)->lockForUpdate()->first();

        $canOrder = $dish
            && $dish->status === 'available'
            && ! $dish->category?->hidden
            && $dish->stock >= $qty;

        if (! $canOrder) {
            return false;
        }

        $dish->stock -= $qty;
        $dish->save(); // model Dish tự chuyển "Hết hàng" khi stock về 0

        return true;
    }

    // TRẢ SUẤT – cũng khóa dòng để không đụng độ với người đang giữ suất cùng lúc
    public function releaseStock(int $id, int $qty): void
    {
        $dish = Dish::query()->whereKey($id)->lockForUpdate()->first();
        if (! $dish) {
            return;
        }

        $dish->stock += $qty;
        $dish->save(); // đang "Hết hàng" vì hết suất → model tự mở bán lại
    }

    public function lockReservation(string $orderId): ?StockReservation
    {
        return StockReservation::where('order_id', $orderId)->lockForUpdate()->first();
    }

    public function saveReservation(string $orderId, array $items, string $status): StockReservation
    {
        return StockReservation::updateOrCreate(['order_id' => $orderId], ['items' => $items, 'status' => $status]);
    }
}
