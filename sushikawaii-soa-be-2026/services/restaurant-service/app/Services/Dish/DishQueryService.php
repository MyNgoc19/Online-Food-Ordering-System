<?php

namespace App\Services\Dish;

use App\Models\Dish;
use App\Repositories\Contracts\DishRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * SERVICE món ăn – PHÍA ĐỌC (CQRS Query): chỉ đọc, không bao giờ sửa dữ liệu.
 * Đọc qua DishRepositoryInterface → Laravel đưa DishCacheRepository → SELECT lấy từ Redis.
 * Phía GHI: DishCommandService.
 */
class DishQueryService
{
    public function __construct(private DishRepositoryInterface $dishes) {}

    // Tìm kiếm / lọc món. $withHidden = false → khách: bỏ món ẩn và món thuộc danh mục ẩn
    public function search(array $filters, bool $withHidden): Collection
    {
        return $this->dishes->search($filters, $withHidden);
    }

    // Chi tiết món: món ẩn (hoặc thuộc danh mục ẩn) → khách nhận 404, nhân viên vẫn xem được
    public function show(Dish $dish, bool $isStaff): Dish
    {
        $dish->load('category');
        $hidden = $dish->status === 'hidden' || $dish->category?->hidden;

        if ($hidden && ! $isStaff) {
            throw new NotFoundHttpException('Không tìm thấy món ăn.');
        }

        return $dish;
    }

    public function priceHistories(Dish $dish): Collection
    {
        return $this->dishes->priceHistories($dish);
    }
}
