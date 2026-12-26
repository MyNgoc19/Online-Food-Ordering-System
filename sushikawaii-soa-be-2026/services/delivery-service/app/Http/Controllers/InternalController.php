<?php

namespace App\Http\Controllers;

use App\Http\Requests\DeliveryRequest;
use App\Http\Resources\DeliveryResource;
use App\Services\Delivery\DeliveryCommandService;
use App\Services\Delivery\DeliveryQueryService;
use Illuminate\Http\JsonResponse;

class InternalController extends Controller
{
    public function __construct(private DeliveryQueryService $query, private DeliveryCommandService $command) {}

    // POST /internal/deliveries – bếp nấu xong → tạo vận đơn GHN
    public function store(DeliveryRequest $request): JsonResponse
    {
        return $this->sendSuccessResponse(new DeliveryResource($this->command->create($request->validated())), 201, true, 'Đã tạo vận đơn GHN.');
    }

    // GET /internal/deliveries/{orderId}
    public function show(string $orderId): JsonResponse
    {
        return $this->sendSuccessResponse(new DeliveryResource($this->query->show($orderId)));
    }

    // POST /internal/deliveries/{orderId}/cancel – khách hủy đơn khi shipper chưa lấy hàng
    public function cancel(string $orderId): JsonResponse
    {
        return $this->sendSuccessResponse(new DeliveryResource($this->command->cancel($orderId)), 200, true, 'Đã hủy vận đơn GHN.');
    }
}
