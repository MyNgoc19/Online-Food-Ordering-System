<?php

namespace App\Repositories\Contracts;

use App\Enums\MovementTypeEnum;
use App\Models\Lot;
use App\Models\StockCount;
use App\Models\StockMovement;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * HỢP ĐỒNG tồn kho: lô, sổ nhập/xuất, kiểm kê.
 * KHÔNG có bản cache: số tồn thay đổi từng giây và phải khóa dòng khi trừ → luôn đọc DB.
 * Các hàm lock*() phải gọi BÊN TRONG DB::transaction.
 */
interface StockRepositoryInterface
{
    // ===== Lô =====
    public function lots(array $filters = []): Collection;

    public function findLot(int $id): ?Lot;

    public function lockLot(int $id): ?Lot;

    // Lô còn hàng của 1 mặt hàng, KHÓA lại, theo FEFO (hết hạn sớm trước).
    // $sellableOnly = true: chỉ lô ACTIVE chưa hết hạn (dùng khi bán)
    public function lockLotsFefo(int $itemId, bool $sellableOnly): Collection;

    // Lô ACTIVE nhập gần nhất (khóa) – nhận phần DƯ khi kiểm kê
    public function lockNewestLot(int $itemId): ?Lot;

    public function createLot(array $data): Lot;

    public function nextLotCode(string $itemCode): string;

    // ===== Sổ nhập / xuất =====
    // Ghi 1 dòng sổ VÀ cập nhật lots.remaining (lô phải đã được khóa). $lot = null: dòng không lô
    public function addMovement(?Lot $lot, int $itemId, MovementTypeEnum $type, float $quantity, array $extra = []): StockMovement;

    public function lotMovements(int $lotId): Collection;

    // Sổ nhập / xuất toàn kho (màn "Lịch sử"): lọc mặt hàng, loại, khoảng ngày
    public function movements(array $filters): \Illuminate\Contracts\Pagination\LengthAwarePaginator;

    public function orderMovements(string $orderId, MovementTypeEnum $type): Collection;

    // Tồn theo sổ (SUM quantity) của mặt hàng / lô, tính tới thời điểm $at
    public function balance(int $itemId, ?int $lotId = null, ?Carbon $at = null): float;

    // Phần "không lô" hiện tại của mặt hàng (âm = đã bán vượt tồn)
    public function unlottedBalance(int $itemId): float;

    // Tồn DÙNG ĐƯỢC của mọi mặt hàng (lô còn hạn + phần không lô): [item_id => số lượng]
    public function stockByItem(): array;

    // Lượng nằm trong lô đã quá hạn: [item_id => số lượng]
    public function expiredByItem(): array;

    // ===== Kiểm kê =====
    public function createCount(array $data): StockCount;

    public function counts(array $filters = []): Collection;

    // ===== Báo cáo / đối chiếu =====
    // Tổng theo mặt hàng trong khoảng thời gian, chia theo loại
    public function summary(Carbon $from, Carbon $to): Collection;

    public function unlottedByItem(): array;

    public function expiringLots(Carbon $before): Collection;

    // Mặt hàng SẮP HẾT: tồn theo sổ < 5 (LOW_STOCK_THRESHOLD) hoặc <= min_stock riêng của mặt hàng.
    // $itemIds rỗng = kiểm tra tất cả
    public function lowStockItems(array $itemIds = []): Collection;

    // Lô có remaining KHÁC tổng sổ (dữ liệu bị lệch)
    public function mismatchedLots(): Collection;
}