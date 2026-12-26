<?php

namespace App\Http\Controllers;

use App\Http\Requests\InventoryRequest;
use App\Services\Catalog\CatalogCommandService;
use App\Services\Catalog\CatalogQueryService;
use Illuminate\Http\JsonResponse;

// /api/ingredients/items | suppliers | recipes – đọc → CatalogQueryService | ghi → CatalogCommandService
class CatalogController extends Controller
{
    public function __construct(private CatalogQueryService $query, private CatalogCommandService $command) {}

    // ===== Mặt hàng =====
    public function items(InventoryRequest $request): JsonResponse
    {
        return $this->sendSuccessResponse($this->query->items($request->validated()));
    }

    public function storeItem(InventoryRequest $request): JsonResponse
    {
        return $this->sendSuccessResponse($this->command->createItem($request->validated()), 201, true, 'Đã thêm mặt hàng.');
    }

    public function updateItem(InventoryRequest $request, int $id): JsonResponse
    {
        return $this->sendSuccessResponse($this->command->updateItem($id, $request->validated()), 200, true, 'Đã cập nhật mặt hàng.');
    }

    // ===== Nhà cung cấp =====
    public function suppliers(InventoryRequest $request): JsonResponse
    {
        return $this->sendSuccessResponse($this->query->suppliers($request->validated()));
    }

    public function storeSupplier(InventoryRequest $request): JsonResponse
    {
        return $this->sendSuccessResponse($this->command->createSupplier($request->validated()), 201, true, 'Đã thêm nhà cung cấp.');
    }

    public function updateSupplier(InventoryRequest $request, int $id): JsonResponse
    {
        return $this->sendSuccessResponse($this->command->updateSupplier($id, $request->validated()), 200, true, 'Đã cập nhật nhà cung cấp.');
    }

    // ===== Định mức =====
    // GET /api/ingredients/recipes – định mức của mọi món
    public function recipes(): JsonResponse
    {
        return $this->sendSuccessResponse($this->query->recipes());
    }

    public function recipe(string $dishId): JsonResponse
    {
        return $this->sendSuccessResponse($this->query->recipe($dishId));
    }

    public function saveRecipe(InventoryRequest $request, string $dishId): JsonResponse
    {
        $this->command->saveRecipe($dishId, $request->validated('items'));

        return $this->sendSuccessResponse($this->query->recipe($dishId), 200, true, 'Đã lưu định mức.');
    }
}
