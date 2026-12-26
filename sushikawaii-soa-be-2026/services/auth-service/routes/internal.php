<?php

use App\Http\Controllers\InternalController;
use Illuminate\Support\Facades\Route;

// Tiền tố /internal – chỉ gọi trong mạng Docker, gateway không mở ra ngoài

Route::controller(InternalController::class)->group(function () {

    // Gateway hỏi "token này là ai?" – cần token hợp lệ
    Route::middleware(['auth:api'])->get('verify', 'verify');

    // /internal/users – service khác lấy thông tin tài khoản
    Route::prefix('users')->group(function () {
        Route::get('/', 'users');
        Route::get('{user}', 'showUser')->whereUuid('user');
    });
});
