<?php

namespace App\Repositories\Cache;

use App\Models\Category;
use App\Repositories\Contracts\CategoryRepositoryInterface;
use App\Repositories\Eloquent\CategoryRepository;
use Illuminate\Database\Eloquent\Collection;

// Bọc ngoài CategoryRepository: SELECT lấy từ Redis, ghi xong thì xóa cache
class CategoryCacheRepository extends CacheRepository implements CategoryRepositoryInterface
{
    public function __construct(private CategoryRepository $db) {}

    public function list(bool $withHidden): Collection
    {
        return $this->remember('categories.list', [$withHidden], fn () => $this->db->list($withHidden));
    }

    // Không cache: dùng để kiểm tra trước khi xóa → cần số mới nhất
    public function countDishes(Category $category): int
    {
        return $this->db->countDishes($category);
    }

    public function create(array $data): Category
    {
        return $this->write(fn () => $this->db->create($data));
    }

    public function update(Category $category, array $data): Category
    {
        return $this->write(fn () => $this->db->update($category, $data));
    }

    public function delete(Category $category): void
    {
        $this->write(fn () => $this->db->delete($category));
    }
}
