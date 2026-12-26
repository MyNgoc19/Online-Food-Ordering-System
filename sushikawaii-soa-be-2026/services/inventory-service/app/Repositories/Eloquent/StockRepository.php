<?php

namespace App\Repositories\Eloquent;

use App\Enums\LotStatusEnum;
use App\Enums\MovementTypeEnum;
use App\Models\Lot;
use App\Models\StockCount;
use App\Models\StockMovement;
use App\Repositories\Contracts\StockRepositoryInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class StockRepository implements StockRepositoryInterface
{
    // Tồn dùng được = lô còn hạn (u) + dòng không lô (n)
    private const USABLE_STOCK = '(COALESCE(u.qty, 0) + COALESCE(n.qty, 0))';

    // ===================== Lô =====================

    public function lots(array $filters = []): Collection
    {
        return Lot::with('item:id,code,name,unit', 'supplier:id,code,name')
            ->when($filters['item_id'] ?? null, fn ($q, $id) => $q->where('item_id', $id))
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when(! ($filters['all'] ?? false), fn ($q) => $q->where('remaining', '>', 0)) // mặc định: chỉ lô còn hàng
            ->orderBy('expiry_at')
            ->orderBy('id')
            ->get();
    }

    public function findLot(int $id): ?Lot
    {
        return Lot::with('item:id,code,name,unit', 'supplier:id,code,name')->find($id);
    }

    public function lockLot(int $id): ?Lot
    {
        return Lot::whereKey($id)->lockForUpdate()->first();
    }

    public function lockLotsFefo(int $itemId, bool $sellableOnly): Collection
    {
        return Lot::where('item_id', $itemId)
            ->where('remaining', '>', 0)
            ->when($sellableOnly, fn ($q) => $q
                ->where('status', LotStatusEnum::ACTIVE->value)
                ->where('expiry_at', '>', now()))
            ->orderBy('expiry_at') // FEFO: hết hạn sớm nhất trước
            ->orderBy('id')        // cùng hạn → lô nhập trước. Thứ tự cố định → mọi request khóa cùng thứ tự, không deadlock
            ->lockForUpdate()
            ->get();
    }

    public function lockNewestLot(int $itemId): ?Lot
    {
        return Lot::where('item_id', $itemId)
            ->where('status', LotStatusEnum::ACTIVE->value)
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->lockForUpdate()
            ->first();
    }

    public function createLot(array $data): Lot
    {
        return Lot::create($data);
    }

    // Mã lô: <mã hàng>-<ngày>-<số thứ tự trong ngày>, vd BO-UC-20261204-02
    public function nextLotCode(string $itemCode): string
    {
        $prefix = $itemCode.'-'.now()->format('Ymd').'-';
        $count = Lot::where('lot_code', 'like', $prefix.'%')->count();

        return $prefix.str_pad((string) ($count + 1), 2, '0', STR_PAD_LEFT);
    }

    // ===================== Sổ nhập / xuất =====================

    /**
     * Chỗ DUY NHẤT thay đổi tồn kho: ghi sổ + cập nhật remaining trong cùng transaction
     * → remaining luôn = SUM(quantity) của lô. Hết hàng → DEPLETED, có hàng lại → ACTIVE.
     */
    public function addMovement(?Lot $lot, int $itemId, MovementTypeEnum $type, float $quantity, array $extra = []): StockMovement
    {
        $movement = StockMovement::create([
            ...$extra,
            'item_id' => $itemId,
            'lot_id' => $lot?->id,
            'type' => $type->value,
            'quantity' => round($quantity, 3),
        ]);

        if ($lot) {
            $lot->remaining = round($lot->remaining + $quantity, 3);

            if ($lot->remaining <= 0) {
                $lot->status = LotStatusEnum::DEPLETED;
            } elseif ($lot->status === LotStatusEnum::DEPLETED) {
                $lot->status = LotStatusEnum::ACTIVE;
            }

            $lot->save(); // remaining < 0 → Postgres chặn bằng CHECK (remaining >= 0)
        }

        return $movement;
    }

    public function lotMovements(int $lotId): Collection
    {
        return StockMovement::where('lot_id', $lotId)->orderBy('created_at')->orderBy('id')->get();
    }

    public function movements(array $filters): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return StockMovement::query()
            ->leftJoin('items as i', 'i.id', '=', 'stock_movements.item_id')
            ->leftJoin('lots as l', 'l.id', '=', 'stock_movements.lot_id')
            ->select('stock_movements.*', 'i.name as item_name', 'i.unit', 'l.lot_code')
            ->when($filters['item_id'] ?? null, fn ($q, $id) => $q->where('stock_movements.item_id', $id))
            ->when($filters['type'] ?? null, fn ($q, $t) => $q->where('stock_movements.type', $t))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->where('stock_movements.created_at', '>=', Carbon::parse($d)->startOfDay()))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->where('stock_movements.created_at', '<=', Carbon::parse($d)->endOfDay()))
            ->orderByDesc('stock_movements.created_at')
            ->orderByDesc('stock_movements.id')
            ->paginate($filters['per_page'] ?? 30);
    }

    public function orderMovements(string $orderId, MovementTypeEnum $type): Collection
    {
        return StockMovement::where('order_id', $orderId)->where('type', $type->value)->orderBy('lot_id')->get();
    }

    public function balance(int $itemId, ?int $lotId = null, ?Carbon $at = null): float
    {
        return round((float) StockMovement::where('item_id', $itemId)
            ->when($lotId, fn ($q) => $q->where('lot_id', $lotId))
            ->when($at, fn ($q) => $q->where('created_at', '<=', $at))
            ->sum('quantity'), 3);
    }

    public function unlottedBalance(int $itemId): float
    {
        return round((float) StockMovement::where('item_id', $itemId)->whereNull('lot_id')->sum('quantity'), 3);
    }

    /**
     * TỒN DÙNG ĐƯỢC của từng mặt hàng = lô ACTIVE còn hạn + phần "bán vượt tồn" (dòng không lô, số âm).
     * Lô đã quá hạn KHÔNG tính: không được bán, chỉ chờ xuất hủy.
     */
    public function stockByItem(): array
    {
        return DB::table('items as i')
            ->leftJoinSub($this->usableLotsQuery(), 'u', 'u.item_id', '=', 'i.id')
            ->leftJoinSub($this->unlottedQuery(), 'n', 'n.item_id', '=', 'i.id')
            ->selectRaw('i.id AS item_id, '.self::USABLE_STOCK.' AS total')
            ->pluck('total', 'item_id')
            ->map(fn ($v) => round((float) $v, 3))
            ->all();
    }

    // Lượng còn nằm trong các lô ĐÃ QUÁ HẠN của từng mặt hàng (chờ xuất hủy)
    public function expiredByItem(): array
    {
        return Lot::where('remaining', '>', 0)
            ->where('expiry_at', '<=', now())
            ->groupBy('item_id')
            ->selectRaw('item_id, SUM(remaining) AS total')
            ->pluck('total', 'item_id')
            ->map(fn ($v) => round((float) $v, 3))
            ->all();
    }

    // Cộng dồn lô còn bán được (cùng điều kiện với lockLotsFefo khi trừ kho)
    private function usableLotsQuery()
    {
        return DB::table('lots')
            ->select('item_id')
            ->selectRaw('SUM(remaining) AS qty')
            ->where('remaining', '>', 0)
            ->where('status', LotStatusEnum::ACTIVE->value)
            ->where('expiry_at', '>', now())
            ->groupBy('item_id');
    }

    // Dòng sổ không gắn lô (bán vượt tồn → âm)
    private function unlottedQuery()
    {
        return DB::table('stock_movements')
            ->select('item_id')
            ->selectRaw('SUM(quantity) AS qty')
            ->whereNull('lot_id')
            ->groupBy('item_id');
    }

    // ===================== Kiểm kê =====================

    public function createCount(array $data): StockCount
    {
        return StockCount::create($data);
    }

    public function counts(array $filters = []): Collection
    {
        return StockCount::query()
            ->when($filters['item_id'] ?? null, fn ($q, $id) => $q->where('item_id', $id))
            ->when($filters['shift_code'] ?? null, fn ($q, $c) => $q->where('shift_code', $c))
            ->when($filters['count_type'] ?? null, fn ($q, $t) => $q->where('count_type', $t))
            ->orderByDesc('counted_at')
            ->limit(200)
            ->get();
    }

    // ===================== Báo cáo / đối chiếu =====================

    /**
     * Mỗi dòng: item_id, sale, waste, returned, adjust_loss, adjust_gain, loss_value
     * loss_value = giá trị hao hụt (WASTE + ADJUST âm) theo giá vốn của lô
     */
    public function summary(Carbon $from, Carbon $to): Collection
    {
        $sum = fn (string $condition) => "COALESCE(SUM(CASE WHEN {$condition} THEN m.quantity END), 0)";

        return DB::table('stock_movements as m')
            ->leftJoin('lots as l', 'l.id', '=', 'm.lot_id')
            ->whereBetween('m.created_at', [$from, $to])
            ->groupBy('m.item_id')
            ->selectRaw('m.item_id')
            ->selectRaw($sum("m.type = 'SALE'").' AS sale')
            ->selectRaw($sum("m.type = 'WASTE'").' AS waste')
            ->selectRaw($sum("m.type = 'RETURN'").' AS returned')
            ->selectRaw($sum("m.type = 'ADJUST' AND m.quantity < 0").' AS adjust_loss')
            ->selectRaw($sum("m.type = 'ADJUST' AND m.quantity > 0").' AS adjust_gain')
            ->selectRaw("COALESCE(SUM(CASE WHEN m.type = 'WASTE' OR (m.type = 'ADJUST' AND m.quantity < 0)
                         THEN -m.quantity * COALESCE(l.unit_cost, 0) END), 0) AS loss_value")
            ->get();
    }

    public function unlottedByItem(): array
    {
        return StockMovement::whereNull('lot_id')
            ->groupBy('item_id')
            ->selectRaw('item_id, SUM(quantity) AS total')
            ->havingRaw('SUM(quantity) <> 0')
            ->pluck('total', 'item_id')
            ->map(fn ($v) => round((float) $v, 3))
            ->all();
    }

    public function expiringLots(Carbon $before): Collection
    {
        return Lot::with('item:id,code,name,unit')
            ->where('remaining', '>', 0)
            ->where('expiry_at', '<=', $before)
            ->orderBy('expiry_at')
            ->get();
    }

    /**
     * SẮP HẾT tính theo SỐ SUẤT còn làm được, không theo số gram:
     *   - Nguyên liệu có trong định mức: 1 suất cần nhiều nhất X (vd cá hồi 120 g cho sashimi)
     *     → sắp hết khi tồn < 5 suất × X  (= 600 g)  – "5" là LOW_STOCK_THRESHOLD
     *   - Chưa có trong định mức: so thẳng với 5 (đơn vị của mặt hàng, vd 5 chai)
     *   - HOẶC tồn <= mức tối thiểu riêng của mặt hàng (nếu có đặt)
     */
    public function lowStockItems(array $itemIds = []): Collection
    {
        $threshold = (float) config('services.inventory.low_stock_threshold', 5);
        $stock = self::USABLE_STOCK; // chỉ tính lô còn hạn
        $perPortion = 'COALESCE(p.per_portion, 1)';

        // Lượng nhiều nhất 1 suất món cần của từng nguyên liệu
        $portions = DB::table('recipes')->select('item_id')->selectRaw('MAX(quantity) AS per_portion')->groupBy('item_id');

        return DB::table('items as i')
            ->leftJoinSub($this->usableLotsQuery(), 'u', 'u.item_id', '=', 'i.id')
            ->leftJoinSub($this->unlottedQuery(), 'n', 'n.item_id', '=', 'i.id')
            ->leftJoinSub($portions, 'p', 'p.item_id', '=', 'i.id')
            ->where('i.is_active', true)
            ->when($itemIds, fn ($q) => $q->whereIn('i.id', $itemIds))
            ->select('i.id as item_id', 'i.code', 'i.name', 'i.unit', 'i.min_stock', 'p.per_portion')
            ->selectRaw("{$stock} AS stock")
            // ngưỡng là số (float) → ghép thẳng vào SQL; truyền "?" thì SQLite so số với chuỗi và luôn đúng
            ->whereRaw("({$stock} < {$threshold} * {$perPortion} OR (i.min_stock > 0 AND {$stock} <= i.min_stock))")
            ->orderByRaw($stock) // còn ít nhất lên đầu
            ->get()
            ->map(fn ($r) => [
                'item_id' => (int) $r->item_id,
                'code' => $r->code,
                'name' => $r->name,
                'unit' => $r->unit,
                'stock' => round((float) $r->stock, 3),
                'min_stock' => round((float) $r->min_stock, 3),
                // còn làm được bao nhiêu suất (null = nguyên liệu chưa có trong định mức món nào)
                'portions_left' => $r->per_portion ? max(0, (int) floor($r->stock / $r->per_portion)) : null,
                'level' => $r->stock <= 0 ? 'OUT' : 'LOW', // OUT = đã hết, LOW = sắp hết
            ]);
    }

    public function mismatchedLots(): Collection
    {
        return DB::table('lots as l')
            ->leftJoin('stock_movements as m', 'm.lot_id', '=', 'l.id')
            ->groupBy('l.id', 'l.lot_code', 'l.remaining')
            ->select('l.id', 'l.lot_code', 'l.remaining')
            ->selectRaw('COALESCE(SUM(m.quantity), 0) AS ledger')
            ->havingRaw('l.remaining <> COALESCE(SUM(m.quantity), 0)')
            ->get();
    }
}