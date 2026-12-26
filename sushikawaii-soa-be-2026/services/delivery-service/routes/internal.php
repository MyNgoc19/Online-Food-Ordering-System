<?php

use App\Http\Controllers\InternalController;
use Illuminate\Support\Facades\Route;

// /internal/deliveries/... – order-service gọi trong mạng Docker
Route::prefix('deliveries')->controller(InternalController::class)->group(function () {
    Route::post('/', 'store');                 // tạo vận đơn GHN
    Route::get('{orderId}', 'show');           // xem đơn giao
    Route::post('{orderId}/cancel', 'cancel'); // hủy vận đơn
});
