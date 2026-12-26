<?php

namespace App\Http\Controllers;

use App\Http\Requests\RestaurantRequest;
use App\Http\Resources\RestaurantResource;
use App\Services\Restaurant\RestaurantCommandService;
use App\Services\Restaurant\RestaurantQueryService;
use Illuminate\Http\JsonResponse;

// CONTROLLER nhà hàng (1 chi nhánh → chỉ XEM và SỬA)
class RestaurantController extends Controller
{
    public function __construct(private RestaurantQueryService $query, private RestaurantCommandService $command) {}

    // GET /api/menu/restaurant – ai cũng xem được
    public function show(): JsonResponse
    {
        return $this->sendSuccessResponse(new RestaurantResource($this->query->current()));
    }

    // PUT /api/menu/restaurant – sửa thông tin, giờ mở cửa, đóng / mở cửa (manager, admin)
    public function update(RestaurantRequest $request): JsonResponse
    {
        return $this->sendSuccessResponse(new RestaurantResource($this->command->update($request->validated())));
    }
}
