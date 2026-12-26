<?php

namespace App\Http\Controllers;

use App\Http\Requests\InventoryRequest;
use App\Services\Stock\StockCommandService;
use Illuminate\Http\JsonResponse;

// API cho order-service gọi (đường dẫn + dữ liệu theo đúng OrderService::deductInventory)
class InternalController extends Controller
{
    public function __construct(private StockCommandService $command) {}

    /**
     * POST /api/v1/internal/inventory/deduct – order-service gọi ngay sau khi thanh toán thành công.
     * order-service đọc "status" ở cấp ngoài cùng: SUCCESS → inventory_status = DEDUCTED.
     * Thiếu nguyên liệu vẫn SUCCESS (ghi "bán vượt tồn", hiện cảnh báo) – không chặn đơn đã thanh toán.
     */
    public function deduct(InventoryRequest $request): JsonResponse
    {
        $data = $request->validated();
        $result = $this->command->consume($data['order_id'], $data['items'], null);

        $msg = $result['already_processed'] ? 'Đơn này đã trừ kho trước đó.'
            : ($result['oversold']->isNotEmpty() ? 'Đã trừ kho – có nguyên liệu bán vượt tồn.' : 'Đã trừ kho.');
        if ($result['low_stock']) {
            $msg .= ' Có '.count($result['low_stock']).' nguyên liệu sắp hết.';
        }

        $response = $this->sendSuccessResponse($result, 200, true, $msg);

        return $response->setData([...$response->getData(true), 'status' => 'SUCCESS']);
    }
}
