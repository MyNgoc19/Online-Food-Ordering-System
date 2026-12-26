<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\StaffOrderController;


Route::group([], function () {
    Route::middleware(['auth.jwt'])->group(function () {
        // ===== Nhân viên – đặt TRƯỚC /orders/{id} để "manage" không bị hiểu là id =====
        Route::prefix('orders/manage')->controller(StaffOrderController::class)->group(function () {
            $staff = 'role:manager,admin,kitchen,shipper';
            $boss = 'role:manager,admin';
            Route::get('/', 'index')->middleware($staff);
            Route::get('/stats', 'stats')->middleware($boss);
            Route::get('/{id}', 'show')->whereUuid('id')->middleware($staff);
            Route::patch('/{id}/status', 'updateStatus')->whereUuid('id')->middleware('role:manager,admin,kitchen');
            Route::post('/{id}/retry-inventory', 'retryInventory')->whereUuid('id')->middleware($boss);
            Route::post('/{id}/retry-delivery', 'retryDelivery')->whereUuid('id')->middleware($boss);
        });

        Route::prefix('orders')->group(function () {
            Route::post('/', [OrderController::class, 'store']);
            Route::get('/', [OrderController::class, 'index']);
            Route::get('/{id}', [OrderController::class, 'show']);
            Route::patch('/{id}', [OrderController::class, 'update']);
            Route::post('/{id}/cancel', [OrderController::class, 'cancel']);
            Route::patch('/{id}/cancel', [OrderController::class, 'cancel']);
            Route::get('/{id}/refunds', [OrderController::class, 'refundStatus']);
        });

        Route::get('/cart', [OrderController::class, 'cart']);
        Route::post('/cart/items', [OrderController::class, 'addCartItem']);
        Route::patch('/cart/items/{id}', [OrderController::class, 'updateCartItem']);
        Route::delete('/cart/items/{id}', [OrderController::class, 'deleteCartItem']);
        Route::get('/addresses', [OrderController::class, 'addresses']);
        Route::post('/addresses', [OrderController::class, 'saveAddress']);
        Route::patch('/addresses/{id}', [OrderController::class, 'updateAddress']);
        Route::delete('/addresses/{id}', [OrderController::class, 'deleteAddress']);
        Route::post('/coupons/validate', [OrderController::class, 'validateCoupon']);
    });

    Route::middleware('internal.service')->prefix('internal/orders')->group(function () {
        Route::patch('/{id}/status', [OrderController::class, 'setStatus']);
        Route::post('/payment-result', [OrderController::class, 'paymentResult']);
        Route::post('/refund-result', [OrderController::class, 'refundResult']);
        Route::post('/delivery-status', [OrderController::class, 'deliveryStatus']); // delivery-service báo GHN đã giao
    });
});
