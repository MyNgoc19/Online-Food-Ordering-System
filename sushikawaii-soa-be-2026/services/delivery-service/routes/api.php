<?php

use App\Http\Controllers\DeliveryController;
use Illuminate\Support\Facades\Route;

/*
 * /api/deliveries/... – gateway chuyển tới delivery-service (prefix "deliveries" trong config/gateway.php)
 */
Route::prefix('deliveries')->controller(DeliveryController::class)->group(function () {

    //Công khai: form địa chỉ + phí ship lúc khách đặt hàng 
    Route::get('provinces', 'provinces');
    Route::get('districts', 'districts');
    Route::get('wards', 'wards');
    Route::post('fee', 'fee');

    //GHN gọi về khi vận đơn đổi trạng thái (giống VNPAY IPN) 
    Route::post('ghn/webhook', 'webhook');

    //Nhân viên theo dõi đơn giao 
    // Nhân viên theo dõi vận đơn GHN (màn "Điều phối giao hàng")
    Route::get('/', 'index')->middleware('role:manager,admin,shipper,kitchen');
    Route::get('{orderId}', 'show')->middleware('role:manager,admin,shipper,kitchen');
});
