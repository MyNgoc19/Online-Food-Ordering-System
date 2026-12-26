<?php

namespace App\Http\Controllers;

use App\Http\Requests\DeliveryRequest;
use App\Http\Resources\DeliveryResource;
use App\Services\Delivery\DeliveryCommandService;
use App\Services\Delivery\DeliveryQueryService;
use Illuminate\Http\JsonResponse;

// CONTROLLER /api/deliveries/...: quyết định đi đâu
class DeliveryController extends Controller
{
    public function __construct(private DeliveryQueryService $query, private DeliveryCommandService $command) {}

    // GET /api/deliveries/provinces – danh sách tỉnh / thành 
    public function provinces(): JsonResponse
    {
        return $this->sendSuccessResponse($this->query->provinces());
    }

    // GET /api/deliveries/districts?province_id=
    public function districts(DeliveryRequest $request): JsonResponse
    {
        return $this->sendSuccessResponse($this->query->districts($request->validated('province_id')));
    }

    // GET /api/deliveries/wards?district_id=
    public function wards(DeliveryRequest $request): JsonResponse
    {
        return $this->sendSuccessResponse($this->query->wards($request->validated('district_id')));
    }

    // POST /api/deliveries/fee – phí ship cho giỏ hàng
    public function fee(DeliveryRequest $request): JsonResponse
    {
        return $this->sendSuccessResponse($this->query->fee($request->validated()));
    }

    // GET /api/deliveries/{orderId} – theo dõi đơn giao 
    public function show(string $orderId): JsonResponse
    {
        return $this->sendSuccessResponse(new DeliveryResource($this->query->show($orderId)));
    }

    // POST /api/deliveries/ghn/webhook –  Luôn trả 200 để GHN không gửi lại
    public function webhook(DeliveryRequest $request): JsonResponse
    {
        $result = $this->command->handleWebhook($request->all(), $request->header('X-Webhook-Token'));

        return $this->sendSuccessResponse(null, 200, $result['success'], $result['msg']);
    }

    // GET /api/deliveries?status=delivering,picked&q=GHN – màn điều phối giao hàng (nhân viên)
    public function index(DeliveryRequest $request): JsonResponse
    {
        $page = $this->query->list($request->validated());

        return $this->sendSuccessPaginateResponse($page, DeliveryResource::collection($page->items()));
    }
}
