<?php

namespace App\Services\Category;

use App\Repositories\Contracts\CategoryRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * SERVICE danh mục – PHÍA ĐỌC (CQRS Query), đọc qua CategoryRepositoryInterface (có cache Redis).
 * Phía GHI: CategoryCommandService.
 */
class CategoryQueryService
{
    public function __construct(private CategoryRepositoryInterface $categories) {}

    // Khách chỉ thấy danh mục đang hiện; nhân viên xin include_hidden thì thấy hết
    public function list(bool $withHidden): Collection
    {
        return $this->categories->list($withHidden);
    }
}
