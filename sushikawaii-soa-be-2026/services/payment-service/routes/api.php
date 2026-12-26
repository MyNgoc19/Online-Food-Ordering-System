<?php

use App\Http\Controllers\PaymentController;
use App\Http\Controllers\StaffPaymentController;
use App\Http\Controllers\VnpayController;
use Illuminate\Support\Facades\Route;

/*
 * Không dùng prefix "v1": gateway chuyển /api/payments/... → payment-service /api/payments/...
 *   VNPAY IPN / return: /api/payments/vnpay/ipn | return (gateway để công khai "GET payments/vnpay*")
 *   /api/internal/...  : chỉ order-service gọi (Bearer SERVICE_INTERNAL_TOKEN)
 */
Route::group([], function () {
    Route::middleware('auth.jwt')->group(function () {
        // Quản lý / admin xem giao dịch + báo cáo
        Route::prefix('payments/manage')->middleware('role:manager,admin')->controller(StaffPaymentController::class)->group(function () {
            Route::get('/', 'index');
            Route::get('/stats', 'stats');
        });

        // Khách xem các lần thanh toán của đơn mình (gateway chỉ chuyển /api/payments/... tới service này)
        Route::get('/payments/order/{orderId}', [
            PaymentController::class,
            'history',
        ])->whereUuid('orderId');

        Route::get('/payments/{id}', [
            PaymentController::class,
            'show',
        ])->whereUuid('id');

        Route::get('/orders/{orderId}/payments', [
            PaymentController::class,
            'history',
        ])->whereUuid('orderId');
    });

    Route::middleware('internal.service')->prefix('internal')->group(function () {
        Route::post('/payments', [
            PaymentController::class,
            'store',
        ]);
        Route::post('/refunds', [
            PaymentController::class,
            'requestRefund',
        ]);
        Route::get('/refunds/{refundRef}', [
            PaymentController::class,
            'showRefund',
        ])->whereUuid('refundRef');
        Route::get('/payments/{paymentId}/refunds', [
            PaymentController::class,
            'refunds',
        ])->whereUuid('paymentId');
    });

    // VNPAY IPN callback.
    Route::match(
        ['GET', 'POST'],
        '/payments/vnpay/ipn',
        [VnpayController::class, 'handle']
    );

    Route::get(
        '/payments/vnpay/return',
        [VnpayController::class, 'paymentReturn']
    );
});
