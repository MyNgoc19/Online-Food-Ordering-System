<?php

use App\Repositories\Contracts\StockRepositoryInterface;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

/*
 * php artisan stock:reconcile – đối chiếu số tồn
 *  1. Mỗi lô: lots.remaining phải = SUM(stock_movements.quantity) của lô
 *  2. Mặt hàng còn phần "không lô" (bán vượt tồn) chưa được xử lý bằng kiểm kê
 */
Artisan::command('stock:reconcile', function (StockRepositoryInterface $stock) {
    $lots = $stock->mismatchedLots();
    foreach ($lots as $lot) {
        $msg = "Lô {$lot->lot_code}: remaining = {$lot->remaining} nhưng sổ = {$lot->ledger}";
        $this->error($msg);
        Log::warning('[stock:reconcile] '.$msg);
    }

    $unlotted = $stock->unlottedByItem();
    foreach ($unlotted as $itemId => $qty) {
        $this->warn("Mặt hàng #{$itemId}: còn {$qty} bán vượt tồn chưa kiểm kê");
    }

    $this->info($lots->isEmpty() ? 'Tất cả lô khớp sổ.' : "Có {$lots->count()} lô lệch sổ.");
})->purpose('Đối chiếu tồn kho với sổ nhập / xuất');

// Chạy mỗi đêm 2h (cần tiến trình "php artisan schedule:work" đang chạy)
Schedule::command('stock:reconcile')->dailyAt('02:00');
