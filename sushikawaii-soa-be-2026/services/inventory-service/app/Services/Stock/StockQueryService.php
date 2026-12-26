<?php

namespace App\Services\Stock;

use App\Repositories\Contracts\CatalogRepositoryInterface;
use App\Repositories\Contracts\StockRepositoryInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

// PHÍA ĐỌC (CQRS Query) – lô, kiểm kê, báo cáo hao hụt, cảnh báo
class StockQueryService
{
    public function __construct(
        private StockRepositoryInterface $stock,
        private CatalogRepositoryInterface $catalog,
    ) {}

    public function lots(array $filters): Collection
    {
        return $this->stock->lots($filters);
    }

    // Chi tiết lô + toàn bộ lịch sử nhập / xuất của lô (truy vết)
    public function lot(int $id): array
    {
        $lot = $this->stock->findLot($id) ?? throw new NotFoundHttpException();

        return [...$lot->toArray(), 'movements' => $this->stock->lotMovements($id)];
    }

    public function movements(array $filters): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return $this->stock->movements($filters);
    }

    public function counts(array $filters): Collection
    {
        return $this->stock->counts($filters);
    }

    /**
     * Báo cáo hao hụt theo mặt hàng:
     *   used        = dùng theo định mức  = −SALE
     *   waste       = hủy có lý do        = −WASTE
     *   unexplained = mất không rõ        = −ADJUST âm
     *   loss_rate   = (waste + unexplained) / (used + waste + unexplained)
     */
    public function shrinkage(Carbon $from, Carbon $to): array
    {
        $items = $this->catalog->items()->keyBy('id');

        return $this->stock->summary($from, $to)->map(function ($row) use ($items) {
            $used = round(-$row->sale, 3);
            $waste = round(-$row->waste, 3);
            $unexplained = round(-$row->adjust_loss, 3);
            $total = $used + $waste + $unexplained;
            $item = $items[$row->item_id] ?? null;

            return [
                'item_id' => (int) $row->item_id,
                'item_code' => $item?->code,
                'item_name' => $item?->name,
                'unit' => $item?->unit,
                'used' => $used,
                'waste' => $waste,
                'unexplained' => $unexplained,
                'adjust_gain' => round((float) $row->adjust_gain, 3),
                'returned' => round(-$row->returned, 3),
                'loss_rate' => $total > 0 ? round(($waste + $unexplained) / $total * 100, 2) : 0.0, // %
                'loss_value' => round((float) $row->loss_value, 0), // VND
            ];
        })->sortByDesc('loss_value')->values()->all();
    }

    // Cảnh báo cho thủ kho / quản lý
    public function alerts(): array
    {
        $items = $this->catalog->items(['active' => true])->keyBy('id');
        $name = fn ($id) => $items->get($id)?->name ?? "#{$id}";

        return [
            // Sắp hết (LOW) / đã hết (OUT): tồn <= mức tối thiểu → cần nhập thêm
            'low_stock' => $this->stock->lowStockItems(),

            // Bán vượt tồn (dòng không lô) → kiểm tra phiếu nhập bị quên, xử lý ở lần kiểm kê tới
            'oversold' => collect($this->stock->unlottedByItem())
                ->map(fn ($qty, $id) => ['item_id' => $id, 'item_name' => $name($id), 'quantity' => $qty])
                ->values(),

            // Lô hết hạn hoặc sắp hết hạn trong 24 giờ → dùng trước / hủy
            'expiring' => $this->stock->expiringLots(now()->addDay())->map(fn ($lot) => [
                'lot_id' => $lot->id,
                'lot_code' => $lot->lot_code,
                'item_name' => $lot->item->name,
                'remaining' => $lot->remaining,
                'expiry_at' => $lot->expiry_at->toIso8601String(),
                'expired' => $lot->expiry_at->isPast(),
            ]),
        ];
    }
}
