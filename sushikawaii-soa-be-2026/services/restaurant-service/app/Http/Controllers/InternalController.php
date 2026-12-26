<?php

namespace App\Http\Controllers;

use App\Http\Requests\StockRequest;
use App\Services\Dish\DishCommandService;
use Illuminate\Http\JsonResponse;

/**
 * API cho service khác gọi trong mạng Docker (gateway KHÔNG mở ra ngoài).
 * Logic chống tranh suất nằm ở DishCommandService::reserve() và Eloquent\DishRepository::reserveStock().
 */
class InternalController extends Controller
{
    public function __construct(private DishCommandService $command) {}

    // POST /internal/dishes/reserve – Order Service gọi KHI TẠO ĐƠN để giữ (trừ) suất
    public function reserve(StockRequest $request): JsonResponse
    {
        $dishes = $this->command->reserve($request->validated('order_id'), $request->validated('items'));

        return $this->sendSuccessResponse($dishes->map(fn ($d) => [
                'id' => $d->id,
                'name' => $d->name,
                'price' => $d->price, // giá thật để Order Service lưu vào đơn
                'stock' => $d->stock,
                'status' => $d->status,
            ]), 200, true, 'Đã giữ suất.');
    }

    // POST /internal/dishes/release – Order Service gọi khi ĐƠN BỊ HỦY / THANH TOÁN LỖI để trả suất
    public function release(StockRequest $request): JsonResponse
    {
        $this->command->release($request->validated('order_id'));

        return $this->sendSuccessResponse(null, 200, true, 'Đã trả suất.');
    }

    // POST /internal/dishes/lookup – Order Service lấy tên / giá / còn bán (giỏ hàng, mã giảm giá)
    public function lookup(StockRequest $request): JsonResponse
    {
        return $this->sendSuccessResponse($this->command->lookup($request->validated('ids')));
    }
}
