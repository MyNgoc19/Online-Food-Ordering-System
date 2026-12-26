<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Services\OrderFlowService;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * /api/orders/manage/... – màn hình NHÂN VIÊN (quản lý, admin, bếp, điều phối giao hàng).
 * Đọc → OrderService | đổi trạng thái → OrderService / OrderFlowService (hủy = hoàn tiền + trả suất)
 */
class StaffOrderController extends Controller
{
    // Bếp chỉ được chuyển bếp → nấu → xong; hủy đơn chỉ quản lý / admin
    private const KITCHEN_STATUSES = ['PREPARING', 'READY'];

    public function __construct(
        private readonly OrderService $orders,
        private readonly OrderFlowService $flow,
    ) {}

    // GET /api/orders/manage?status=CONFIRMED,PREPARING&q=SK-&from=2026-12-01&to=2026-12-31&page=1
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', 'string', 'max:200'],
            'q' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return $this->successResponse('Orders retrieved successfully.', $this->orders->listForStaff($filters));
    }

    public function show(string $id): JsonResponse
    {
        return $this->successResponse('Order retrieved successfully.', $this->orders->findForStaff($id));
    }

    // PATCH /api/orders/manage/{id}/status { status, reason? }
    public function updateStatus(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['PREPARING', 'READY', 'CANCELLED'])],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        if ($request->user()->role === 'kitchen' && ! in_array($data['status'], self::KITCHEN_STATUSES, true)) {
            throw new AccessDeniedHttpException('Bếp chỉ được chuyển sang Đang nấu / Nấu xong.');
        }

        $result = match (OrderStatus::from($data['status'])) {
            OrderStatus::Cancelled => $this->flow->cancelByRestaurant($id, $data['reason'] ?? null), // hoàn tiền + trả suất
            OrderStatus::Ready => $this->orders->markOrderReady($id),                                // tạo vận đơn GHN
            default => $this->orders->updateOrderStatus($id, OrderStatus::Preparing),
        };

        return $this->successResponse('Order status updated successfully.', $result);
    }

    // Trừ kho sau thanh toán bị lỗi → bấm lại
    public function retryInventory(string $id): JsonResponse
    {
        return $this->successResponse('Inventory deducted successfully.', $this->flow->retryInventory($id));
    }

    // Tạo vận đơn GHN lúc "Nấu xong" bị lỗi → bấm lại
    public function retryDelivery(string $id): JsonResponse
    {
        return $this->successResponse('Delivery created successfully.', $this->orders->retryDelivery($id));
    }

    // GET /api/orders/manage/stats?from=2026-12-01&to=2026-12-31 – báo cáo cho quản lý
    public function stats(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        return $this->successResponse('Order statistics retrieved successfully.', $this->orders->stats(
            $data['from'] ?? now()->subDays(6)->toDateString(),
            $data['to'] ?? now()->toDateString(),
        ));
    }
}
