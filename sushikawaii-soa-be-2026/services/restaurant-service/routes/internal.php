<?php

use App\Http\Controllers\InternalController;
use Illuminate\Support\Facades\Route;

// API NỘI BỘ giữa các microservice: /internal/dishes/... (gateway không mở ra ngoài)
Route::prefix('dishes')->controller(InternalController::class)->group(function () {
    Route::post('reserve', 'reserve'); // giữ suất khi Order Service tạo đơn
    Route::post('release', 'release'); // trả suất khi đơn bị hủy / thanh toán lỗi (bù trừ Saga)
    Route::post('lookup', 'lookup');   // tên / giá / còn bán của nhiều món
});
