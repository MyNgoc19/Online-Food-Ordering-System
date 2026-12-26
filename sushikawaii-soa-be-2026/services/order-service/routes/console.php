<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * orders:expire-unpaid – mỗi phút: đơn quá hạn thanh toán (15 phút) → hủy + trả suất
 * (cần tiến trình "php artisan schedule:work")
 */
Artisan::command('orders:expire-unpaid', function (\App\Services\OrderFlowService $flow) {
    $this->info('Đã hủy '.$flow->expireUnpaid().' đơn quá hạn thanh toán.');
})->purpose('Hủy đơn quá hạn thanh toán và trả suất');

\Illuminate\Support\Facades\Schedule::command('orders:expire-unpaid')->everyMinute()->withoutOverlapping();
