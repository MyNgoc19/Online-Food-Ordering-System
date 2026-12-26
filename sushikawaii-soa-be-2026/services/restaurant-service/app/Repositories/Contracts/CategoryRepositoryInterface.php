<?php

namespace App\Repositories\Contracts;

use App\Models\Category;
use Illuminate\Database\Eloquent\Collection;

// HỢP ĐỒNG cho kho danh mục (Eloquent\CategoryRepository và Cache\CategoryCacheRepository cùng implements)
interface CategoryRepositoryInterface
{
    // ĐỌC
    public function list(bool $withHidden): Collection;

    public function countDishes(Category $category): int;

    // GHI
    public function create(array $data): Category;

    public function update(Category $category, array $data): Category;

    public function delete(Category $category): void;
}
