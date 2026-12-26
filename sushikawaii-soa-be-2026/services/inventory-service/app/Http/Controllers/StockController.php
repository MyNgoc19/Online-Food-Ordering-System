<?php

namespace App\Http\Controllers;

use App\Enums\MovementTypeEnum;
use App\Http\Requests\InventoryRequest;
use App\Services\Stock\StockCommandService;
use App\Services\Stock\StockQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

// /api/ingredients/lots | counts | reports | alerts – đọc → StockQueryService | ghi → StockCommandService
class StockController extends Controller
{
    public function __construct(private StockQueryService $query, private StockCommandService $command) {}

    // ===== Lô =====
    public function lots(InventoryRequest $request): JsonResponse
    {
        return $this->sendSuccessResponse($this->query->lots($request->validated()));
    }

    public function showLot(int $id): JsonResponse
    {
        return $this->sendSuccessResponse($this->query->lot($id));
    }

    // Nhập lô mới
    public function receive(InventoryRequest $request): JsonResponse
    {
        return $this->sendSuccessResponse($this->command->receive($request->validated(), $this->userId($request)), 201, true, 'Đã nhập lô.');
    }

    public function waste(InventoryRequest $request, int $id): JsonResponse
    {
        return $this->remove($request, $id, MovementTypeEnum::WASTE, 'Đã ghi hủy hàng.');
    }

    public function returnLot(InventoryRequest $request, int $id): JsonResponse
    {
        return $this->remove($request, $id, MovementTypeEnum::RETURN, 'Đã ghi trả nhà cung cấp.');
    }

    // GET /api/ingredients/movements?item_id=&type=&from=&to=&page= – sổ nhập / xuất toàn kho
    public function movements(InventoryRequest $request): JsonResponse
    {
        $page = $this->query->movements($request->validated());

        return $this->sendSuccessPaginateResponse($page, $page->items());
    }

    // ===== Kiểm kê =====
    public function counts(InventoryRequest $request): JsonResponse
    {
        return $this->sendSuccessResponse($this->query->counts($request->validated()));
    }

    public function count(InventoryRequest $request): JsonResponse
    {
        $count = $this->command->count($request->validated(), $this->userId($request));
        $diff = round($count->counted_qty - $count->book_qty, 3);
        $msg = $diff == 0 ? 'Đã ghi kiểm kê – khớp sổ.' : "Đã ghi kiểm kê – chênh lệch {$diff}.";

        return $this->sendSuccessResponse($count, 201, true, $msg.$this->alertText([$count->item_id]));
    }

    // ===== Báo cáo / cảnh báo =====
    public function shrinkage(InventoryRequest $request): JsonResponse
    {
        $from = Carbon::parse($request->validated('from'))->startOfDay();
        $to = Carbon::parse($request->validated('to'))->endOfDay();

        return $this->sendSuccessResponse($this->query->shrinkage($from, $to));
    }

    public function alerts(): JsonResponse
    {
        return $this->sendSuccessResponse($this->query->alerts());
    }

    private function remove(InventoryRequest $request, int $id, MovementTypeEnum $type, string $msg): JsonResponse
    {
        $data = $request->validated();
        $lot = $this->command->remove($id, $type, (float) $data['quantity'], $data['reason'], $this->userId($request));

        return $this->sendSuccessResponse($lot, 200, true, $msg.$this->alertText([$lot->item_id]));
    }

    // Nối cảnh báo sắp hết hàng vào câu thông báo, vd " Cảnh báo: Trứng cá hồi sắp hết (còn 4 hop)."
    private function alertText(array $itemIds): string
    {
        $low = $this->command->lowStockAlert($itemIds);

        return $low ? ' Cảnh báo: '.implode(', ', array_map(fn ($i) => sprintf('%s %s (còn %s %s%s)',
            $i['name'], $i['level'] === 'OUT' ? 'đã hết' : 'sắp hết', $i['stock'], $i['unit'],
            $i['portions_left'] !== null ? ", đủ {$i['portions_left']} suất" : ''), $low)).'.' : '';
    }

    // Gateway gắn X-User-Id sau khi kiểm tra token
    private function userId(Request $request): int
    {
        return (int) $request->header('X-User-Id');
    }
}
