<?php

namespace App\Http\Controllers;

use App\Http\Requests\DishRequest;
use App\Http\Resources\DishResource;
use App\Models\Dish;
use App\Services\Dish\DishCommandService;
use App\Services\Dish\DishQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// CONTROLLER món ăn: quyết định đi đâu – GET → DishQueryService | ghi → DishCommandService
class DishController extends Controller
{
    public function __construct(private DishQueryService $query, private DishCommandService $command) {}

    /**
     * GET /api/menu/dishes – danh sách + TÌM KIẾM món
     *   ?q=ca hoi          tìm theo tên/mô tả (không dấu cũng được)
     *   ?category=sushi    lọc theo danh mục (slug hoặc id)
     *   ?featured=1        chỉ món nổi bật
     *   ?status=available  lọc theo trạng thái
     *   ?include_hidden=1  (nhân viên) hiện cả món đang ẩn
     */
    public function index(Request $request): JsonResponse
    {
        $filters = [
            'q' => $request->input('q'),
            'category' => $request->input('category'),
            'featured' => $request->boolean('featured'),
            'status' => $request->input('status'),
        ];

        return $this->sendSuccessResponse(DishResource::collection($this->query->search($filters, $this->showHidden($request))));
    }

    // GET /api/menu/dishes/{dish}
    public function show(Request $request, Dish $dish): JsonResponse
    {
        return $this->sendSuccessResponse(new DishResource($this->query->show($dish, $this->isStaff($request))));
    }

    // POST /api/menu/dishes – thêm món (manager)
    public function store(DishRequest $request): JsonResponse
    {
        return $this->sendSuccessResponse(new DishResource($this->command->create($request->validated())), 201);
    }

    // PUT /api/menu/dishes/{dish} – sửa thông tin món (manager)
    public function update(DishRequest $request, Dish $dish): JsonResponse
    {
        return $this->sendSuccessResponse(new DishResource($this->command->update($dish, $request->validated())));
    }

    // DELETE /api/menu/dishes/{dish} – xóa món
    public function destroy(Dish $dish): JsonResponse
    {
        $this->command->delete($dish);

        return $this->sendSuccessResponse(null, 200, true, 'Đã xóa món ăn.');
    }

    // PATCH /api/menu/dishes/{dish}/price – cập nhật giá (giá cũ được lưu vào lịch sử)
    public function updatePrice(DishRequest $request, Dish $dish): JsonResponse
    {
        return $this->sendSuccessResponse(new DishResource($this->command->updatePrice($dish, $request->validated('price'))));
    }

    // GET /api/menu/dishes/{dish}/price-history – lịch sử giá (manager)
    public function priceHistory(Dish $dish): JsonResponse
    {
        return $this->sendSuccessResponse([
            'dish_id' => $dish->id,
            'dish_name' => $dish->name,
            'current_price' => $dish->price,
            'histories' => $this->query->priceHistories($dish)->map(fn ($h) => [
                'id' => $h->id,
                'old_price' => $h->old_price,
                'new_price' => $h->new_price,
                'changed_by' => $h->changed_by,
                'changed_by_role' => $h->changed_by_role,
                'changed_at' => $h->created_at->toIso8601String(),
            ]),
        ]);
    }

    // PATCH /api/menu/dishes/{dish}/status – còn hàng / hết hàng / ngừng bán (manager, admin, kitchen)
    public function updateStatus(DishRequest $request, Dish $dish): JsonResponse
    {
        return $this->sendSuccessResponse(new DishResource($this->command->updateStatus($dish, $request->validated('status'))));
    }

    // PATCH /api/menu/dishes/{dish}/stock – số suất còn lại (manager, admin, kitchen)
    public function updateStock(DishRequest $request, Dish $dish): JsonResponse
    {
        return $this->sendSuccessResponse(new DishResource($this->command->updateStock($dish, $request->validated('stock'))));
    }

    // POST /api/menu/dishes/{dish}/image – tải ảnh (multipart/form-data, trường "image")
    public function uploadImage(DishRequest $request, Dish $dish): JsonResponse
    {
        return $this->sendSuccessResponse(new DishResource($this->command->uploadImage($dish, $request->file('image'))));
    }
}
