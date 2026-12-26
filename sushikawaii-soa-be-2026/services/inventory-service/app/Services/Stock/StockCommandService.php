<?php

namespace App\Services\Stock;

use App\Enums\CountTypeEnum;
use App\Enums\LotStatusEnum;
use App\Enums\MovementTypeEnum;
use App\Models\Lot;
use App\Models\StockCount;
use App\Repositories\Contracts\CatalogRepositoryInterface;
use App\Repositories\Contracts\StockRepositoryInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * PHÍA GHI (CQRS Command) – mọi thay đổi tồn kho.
 * Quy tắc chung: khóa lô (lockForUpdate) → ghi sổ + sửa remaining (StockRepository::addMovement)
 * trong CÙNG 1 transaction. Vi phạm quy tắc → \DomainException → 409.
 */
class StockCommandService
{
    public function __construct(
        private StockRepositoryInterface $stock,
        private CatalogRepositoryInterface $catalog,
    ) {}

    // ===================== Nhập / hủy / trả =====================

    // Nhập 1 lô mới = tạo lô (remaining 0) + ghi RECEIPT (+) → remaining = số nhập
    public function receive(array $data, ?int $userId): Lot
    {
        $item = $this->catalog->findItem($data['item_id']);
        if (! $item?->is_active) {
            throw new \DomainException('Mặt hàng không tồn tại hoặc đã ngừng sử dụng.');
        }
        if (! empty($data['supplier_id']) && ! $this->catalog->findSupplier($data['supplier_id'])?->is_active) {
            throw new \DomainException('Nhà cung cấp không tồn tại hoặc đã ngừng hợp tác.');
        }

        return DB::transaction(function () use ($data, $item, $userId) {
            $lot = $this->stock->createLot([
                'lot_code' => $this->stock->nextLotCode($item->code),
                'supplier_lot_code' => $data['supplier_lot_code'] ?? null,
                'item_id' => $item->id,
                'supplier_id' => $data['supplier_id'] ?? null,
                'qty_in' => $data['quantity'],
                'remaining' => 0,
                'unit_cost' => $data['unit_cost'],
                'received_at' => $data['received_at'] ?? now(),
                'expiry_at' => $data['expiry_at'],
                'status' => LotStatusEnum::ACTIVE,
                'created_by' => $userId,
            ]);

            $this->stock->addMovement($lot, $item->id, MovementTypeEnum::RECEIPT, $data['quantity'], [
                'reason' => $data['note'] ?? null,
                'created_by' => $userId,
            ]);

            return $lot->load('item:id,code,name,unit', 'supplier:id,code,name');
        });
    }

    // Hủy (WASTE) hoặc trả NCC (RETURN) 1 phần lô – bắt buộc có lý do
    public function remove(int $lotId, MovementTypeEnum $type, float $quantity, string $reason, ?int $userId): Lot
    {
        return DB::transaction(function () use ($lotId, $type, $quantity, $reason, $userId) {
            $lot = $this->stock->lockLot($lotId) ?? throw new NotFoundHttpException();

            if ($quantity > $lot->remaining) {
                throw new \DomainException("Lô {$lot->lot_code} chỉ còn {$lot->remaining}, không thể ".mb_strtolower($type->label())." {$quantity}.");
            }

            $this->stock->addMovement($lot, $lot->item_id, $type, -$quantity, ['reason' => $reason, 'created_by' => $userId]);

            return $lot;
        });
    }

    // ===================== Trừ kho theo đơn =====================

    /**
     * order-service gọi NGAY SAU KHI THANH TOÁN THÀNH CÔNG. $items: [['menu_item_id' => '...', 'quantity' => 2], ...]
     *  1. Đơn đã trừ rồi → trả lại kết quả cũ (order-service gửi lại không bị trừ 2 lần)
     *  2. Cộng nhu cầu THEO NGUYÊN LIỆU cho cả đơn (2 món cùng dùng cá hồi → gộp 1 số)
     *  3. Mỗi nguyên liệu: trừ FEFO vào các lô ACTIVE chưa hết hạn
     *  4. Thiếu → ghi 1 dòng SALE không lô (KHÔNG chặn bán) → hiện cảnh báo "bán vượt tồn"
     */
    public function consume(string $orderId, array $items, ?int $userId): array
    {
        if ($this->stock->orderMovements($orderId, MovementTypeEnum::SALE)->isNotEmpty()) {
            return $this->consumeResult($orderId, true, []);
        }

        $recipes = $this->catalog->recipesOf(array_column($items, 'menu_item_id'));
        $need = [];
        $noRecipe = [];
        foreach ($items as $line) {
            $dishId = (string) $line['menu_item_id'];
            if (empty($recipes[$dishId])) {
                $noRecipe[] = $dishId; // món chưa khai báo định mức → không trừ, báo lại để bổ sung
                continue;
            }
            foreach ($recipes[$dishId] as $r) {
                $need[$r['item_id']] = ($need[$r['item_id']] ?? 0) + $r['quantity'] * $line['quantity'];
            }
        }
        ksort($need); // khóa theo thứ tự item_id cố định → 2 đơn chạy song song không deadlock

        try {
            DB::transaction(function () use ($orderId, $need, $userId) {
                foreach ($need as $itemId => $qty) {
                    $extra = ['order_id' => $orderId, 'created_by' => $userId];
                    [$taken, $left] = $this->takeFefo($this->stock->lockLotsFefo($itemId, true), $qty);

                    foreach ($taken as [$lot, $part]) {
                        $this->stock->addMovement($lot, $itemId, MovementTypeEnum::SALE, -$part, $extra);
                    }
                    if ($left > 0) {
                        $this->stock->addMovement(null, $itemId, MovementTypeEnum::SALE, -$left, [...$extra, 'reason' => 'Bán vượt tồn – chưa có lô']);
                    }
                }
            });
        } catch (UniqueConstraintViolationException) {
            // 2 request cùng đơn chạy song song: request sau đụng UNIQUE → coi như đã xử lý
            return $this->consumeResult($orderId, true, $noRecipe);
        }

        return $this->consumeResult($orderId, false, $noRecipe);
    }

    // ===================== Kiểm kê =====================

    /**
     * SHIFT    (theo ca, theo mặt hàng): book = tổng sổ của mặt hàng tại counted_at (gồm cả dòng không lô)
     *          → đưa phần không lô về 0, phần còn lại: thiếu thì trừ FEFO, dư thì cộng vào lô ACTIVE mới nhất
     * PERIODIC (10 ngày, theo lô)      : book = tổng sổ của lô tại counted_at → ADJUST vào chính lô đó
     * Mọi dòng ADJUST gắn count_id → biết chênh lệch đến từ lần đếm nào, ai đếm.
     */
    public function count(array $data, int $userId): StockCount
    {
        $type = CountTypeEnum::from($data['count_type']);
        $countedAt = isset($data['counted_at']) ? Carbon::parse($data['counted_at']) : now();

        return DB::transaction(function () use ($data, $type, $countedAt, $userId) {
            $lot = null;
            if ($type === CountTypeEnum::PERIODIC) {
                $lot = $this->stock->lockLot($data['lot_id']) ?? throw new NotFoundHttpException();
                $itemId = $lot->item_id;
            } else {
                $itemId = $data['item_id'];
                if ($this->stock->counts(['shift_code' => $data['shift_code'], 'item_id' => $itemId])->isNotEmpty()) {
                    throw new \DomainException("Mặt hàng này đã được kiểm trong ca {$data['shift_code']}.");
                }
                $lots = $this->stock->lockLotsFefo($itemId, false); // khóa trước khi tính số sổ
            }

            $book = $this->stock->balance($itemId, $lot?->id, $countedAt);
            $variance = round($data['counted_qty'] - $book, 3);

            $count = $this->stock->createCount([
                'count_type' => $type,
                'shift_code' => $type === CountTypeEnum::SHIFT ? $data['shift_code'] : null,
                'item_id' => $itemId,
                'lot_id' => $lot?->id,
                'book_qty' => $book,
                'counted_qty' => $data['counted_qty'],
                'counted_by' => $userId,
                'counted_at' => $countedAt,
                'note' => $data['note'] ?? null,
            ]);
            $extra = ['count_id' => $count->id, 'reason' => "Kiểm kê #{$count->id}", 'created_by' => $userId];

            if ($type === CountTypeEnum::PERIODIC) {
                if ($variance != 0) {
                    if ($lot->remaining + $variance < 0) {
                        throw new \DomainException("Lô {$lot->lot_code} đã xuất thêm sau giờ đếm, số đếm không còn khớp – hãy đếm lại.");
                    }
                    $this->stock->addMovement($lot, $itemId, MovementTypeEnum::ADJUST, $variance, $extra);
                }

                return $count;
            }

            // SHIFT: phần không lô đưa về 0, phần còn lại chia vào lô
            $unlotted = $this->stock->unlottedBalance($itemId);
            $rest = round($variance + $unlotted, 3);
            $unlottedAdjust = -$unlotted;

            if ($rest > 0) {
                $newest = $this->stock->lockNewestLot($itemId)
                    ?? throw new \DomainException('Kiểm thấy dư nhưng mặt hàng chưa có lô đang dùng – hãy nhập phiếu nhập còn thiếu trước.');
                $this->stock->addMovement($newest, $itemId, MovementTypeEnum::ADJUST, $rest, $extra);
            } elseif ($rest < 0) {
                [$taken, $left] = $this->takeFefo($lots, -$rest);
                foreach ($taken as [$l, $part]) {
                    $this->stock->addMovement($l, $itemId, MovementTypeEnum::ADJUST, -$part, $extra);
                }
                $unlottedAdjust -= $left; // trường hợp hiếm: đếm lùi giờ, lô đã xuất thêm sau đó
            }

            if (round($unlottedAdjust, 3) != 0) {
                $this->stock->addMovement(null, $itemId, MovementTypeEnum::ADJUST, $unlottedAdjust,
                    [...$extra, 'reason' => "Kiểm kê #{$count->id} – xử lý phần bán vượt tồn"]);
            }

            return $count;
        });
    }

    /**
     * BÁO ĐỘNG SẮP HẾT HÀNG – gọi sau mỗi lần kho bị trừ (bán, hủy, trả NCC, kiểm kê thiếu).
     * Ghi log cảnh báo + trả danh sách cho controller hiện lên cho người dùng / order-service.
     */
    public function lowStockAlert(array $itemIds): array
    {
        $low = $this->stock->lowStockItems(array_values(array_unique($itemIds)))->all();

        foreach ($low as $i) {
            Log::warning(sprintf('[kho] %s %s: còn %s %s',
                $i['level'] === 'OUT' ? 'ĐÃ HẾT' : 'SẮP HẾT', $i['name'], $i['stock'], $i['unit']));
        }

        return $low;
    }

    // ===================== Nội bộ =====================

    /**
     * Chia $need vào các lô (đã sắp FEFO). Trả về [[ [lot, phần lấy], ... ], phần còn thiếu]
     * Dùng chung cho trừ kho bán hàng và kiểm kê thiếu.
     */
    private function takeFefo(Collection $lots, float $need): array
    {
        $taken = [];
        foreach ($lots as $lot) {
            if ($need <= 0) {
                break;
            }
            $part = round(min($lot->remaining, $need), 3);
            if ($part > 0) {
                $taken[] = [$lot, $part];
                $need = round($need - $part, 3);
            }
        }

        return [$taken, max(0, $need)];
    }

    private function consumeResult(string $orderId, bool $already, array $noRecipe): array
    {
        $sales = $this->stock->orderMovements($orderId, MovementTypeEnum::SALE);
        $lowStock = $this->lowStockAlert($sales->pluck('item_id')->all());

        return [
            'order_id' => $orderId,
            'already_processed' => $already,
            'movements' => $sales->map(fn ($m) => [
                'item_id' => $m->item_id, 'lot_id' => $m->lot_id, 'quantity' => $m->quantity,
            ])->values(),
            'oversold' => $sales->whereNull('lot_id')->map(fn ($m) => [
                'item_id' => $m->item_id, 'quantity' => -$m->quantity,
            ])->values(),
            'dishes_without_recipe' => array_values(array_unique($noRecipe)),
            'low_stock' => $lowStock, // nguyên liệu của đơn này đang sắp hết / đã hết
        ];
    }
}
