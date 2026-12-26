<?php

namespace App\Services\Category;

use App\Models\Category;
use App\Repositories\Contracts\CategoryRepositoryInterface;
use App\Repositories\Contracts\ImageRepositoryInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

// SERVICE danh mục – PHÍA GHI (CQRS Command): thêm / sửa / ẩn hiện / đổi ảnh / xóa
class CategoryCommandService
{
    public function __construct(
        private CategoryRepositoryInterface $categories,
        private ImageRepositoryInterface $images,
    ) {}

    public function create(array $data): Category
    {
        return $this->categories->create($data);
    }

    // Quy tắc: đổi ảnh → xóa ảnh upload cũ trong bảng images (cùng 1 transaction)
    public function update(Category $category, array $data): Category
    {
        return DB::transaction(function () use ($category, $data) {
            $oldImage = $category->image;
            $category = $this->categories->update($category, $data);

            if (array_key_exists('image', $data) && $oldImage !== $category->image) {
                $this->images->delete($oldImage);
            }

            return $category;
        });
    }

    // Ẩn danh mục → khách không thấy danh mục và mọi món trong đó, không đặt được
    public function setHidden(Category $category, bool $hidden): Category
    {
        return $this->categories->update($category, ['hidden' => $hidden]);
    }

    // Mã hóa ảnh thành base64 lưu vào bảng images, danh mục giữ đường dẫn; ảnh cũ bị xóa (xem update)
    public function uploadImage(Category $category, UploadedFile $file): Category
    {
        return $this->update($category, ['image' => $this->images->store($file, 'categories')]);
    }

    // Quy tắc: chỉ xóa được danh mục KHÔNG còn món
    public function delete(Category $category): void
    {
        $count = $this->categories->countDishes($category);
        if ($count > 0) {
            throw new \DomainException("Danh mục còn {$count} món. Hãy chuyển món sang danh mục khác hoặc xóa món trước.");
        }

        DB::transaction(function () use ($category) {
            $this->categories->delete($category);
            $this->images->delete($category->image);
        });
    }
}
