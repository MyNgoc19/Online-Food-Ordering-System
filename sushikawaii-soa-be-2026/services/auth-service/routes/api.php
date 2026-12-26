<?php

use App\Enums\RoleEnum;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

/*
 * Tất cả route trong file này tự có tiền tố /api. Gom theo nhóm:
 *   /api/auth/...   – đăng ký, đăng nhập, token, hồ sơ của chính mình
 *   /api/users/...  – admin quản lý tài khoản
 *   /api/roles      – danh sách role (admin)
 *
 * auth:api  → guard "api" (driver jwt) khai báo trong config/auth.php: kiểm tra JWT hợp lệ
 * Tài khoản bị khóa → CheckActive (gắn sẵn trong nhóm api) chặn, không cần ghi thêm ở đây
 */

// ===== /api/auth =====
Route::prefix('auth')->controller(AuthController::class)->group(function () {

    // Không cần đăng nhập – tối đa 10 lần / phút
    Route::middleware('throttle:10,1')->group(function () {
        Route::post('register', 'register');
        Route::post('login', 'login');
        // refresh KHÔNG dùng auth:api vì token gửi lên có thể ĐÃ HẾT HẠN (vẫn đổi được trong thời gian refresh)
        Route::post('refresh', 'refresh');
    });

    // Cần đăng nhập (cả 6 role)
    Route::middleware(['auth:api'])->group(function () {
        Route::post('logout', 'logout');
        Route::get('me', 'me');
        Route::put('profile', 'updateProfile');
        Route::put('password', 'changePassword');
    });
});

// ===== Chỉ admin =====
Route::middleware(['auth:api', RoleEnum::middleware(RoleEnum::ADMIN)])->group(function () {

    Route::get('roles', [UserController::class, 'roles']);

    // /api/users
    Route::prefix('users')->controller(UserController::class)->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::get('{user}', 'show')->whereUuid('user');
        Route::put('{user}/role', 'updateRole')->whereUuid('user');
        Route::patch('{user}/status', 'updateStatus')->whereUuid('user');
    });
});
