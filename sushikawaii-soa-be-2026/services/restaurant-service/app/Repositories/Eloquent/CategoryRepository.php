<?php

namespace App\Repositories\Eloquent;

use App\Models\Category;
use App\Repositories\Contracts\CategoryRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

// REPOSITORY (DB) – chỉ làm việc với bảng categories (SELECT / INSERT / UPDATE / DELETE)
class CategoryRepository implements CategoryRepositoryInterface
{
    // Danh sách kèm số món; $withHidden = false → bỏ danh mục đang ẩn
    public function list(bool $withHidden): Collection
    {
        return Category::withCount('dishes')
            ->when(! $withHidden, fn ($query) => $query->where('hidden', false))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    public function create(array $data): Category
    {
        return Category::create($data)->loadCount('dishes');
    }

    // Sửa các cột trong $data (dùng chung cho sửa thông tin, ẩn/hiện, đổi ảnh)
    public function update(Category $category, array $data): Category
    {
        $category->forceFill($data)->save(); // forceFill: cho phép cả cột không nằm trong $fillable (hidden)

        return $category->loadCount('dishes');
    }

    public function countDishes(Category $category): int
    {
        return $category->dishes()->count();
    }

    public function delete(Category $category): void
    {
        $category->delete();
    }
}
