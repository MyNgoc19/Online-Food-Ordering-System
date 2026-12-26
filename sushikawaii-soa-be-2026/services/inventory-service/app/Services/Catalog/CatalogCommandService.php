<?php

namespace App\Services\Catalog;

use App\Models\Item;
use App\Models\Supplier;
use App\Repositories\Contracts\CatalogRepositoryInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

// PHÍA GHI (CQRS Command) – mặt hàng, nhà cung cấp, định mức
class CatalogCommandService
{
    public function __construct(private CatalogRepositoryInterface $catalog) {}

    public function createItem(array $data): Item
    {
        return $this->catalog->createItem($data);
    }

    public function updateItem(int $id, array $data): Item
    {
        $item = $this->catalog->findItem($id) ?? throw new NotFoundHttpException();

        // Đổi đơn vị khi đã có định mức / tồn kho sẽ làm sai toàn bộ số cũ (g → kg là lệch 1000 lần)
        if (isset($data['unit']) && $data['unit'] !== $item->unit && $item->lots()->exists()) {
            throw new \DomainException('Mặt hàng đã có lô nhập, không được đổi đơn vị. Hãy tạo mặt hàng mới.');
        }

        return $this->catalog->updateItem($item, $data);
    }

    public function createSupplier(array $data): Supplier
    {
        return $this->catalog->createSupplier($data);
    }

    public function updateSupplier(int $id, array $data): Supplier
    {
        $supplier = $this->catalog->findSupplier($id) ?? throw new NotFoundHttpException();

        return $this->catalog->updateSupplier($supplier, $data);
    }

    // Thay toàn bộ định mức của 1 món. dish_id không kiểm tra với restaurant-service (khác service, không FK)
    public function saveRecipe(string $dishId, array $rows): void
    {
        foreach ($rows as $row) {
            $item = $this->catalog->findItem($row['item_id']);
            if (! $item?->is_active) {
                throw new \DomainException("Nguyên liệu #{$row['item_id']} không tồn tại hoặc đã ngừng sử dụng.");
            }
        }

        $this->catalog->replaceRecipe($dishId, $rows);
    }
}
