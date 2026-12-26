<?php

use App\Http\Controllers\CategoryController;
use App\Http\Controllers\DishController;
use App\Http\Controllers\ImageController;
use App\Http\Controllers\RestaurantController;
use Illuminate\Support\Facades\Route;

/*
 * Mọi API của restaurant-service nằm dưới /api/menu, gom theo nhóm:
 *   /api/menu/restaurant   – nhà hàng
 *   /api/menu/categories   – danh mục
 *   /api/menu/dishes       – món ăn
 *   /api/menu/images       – ảnh upload (lưu base64 trong DB)
 * Mỗi nhóm: prefix + controller() → bên trong chỉ cần ghi tên hàm, không lặp lại tên controller.
 * Phân quyền theo header X-User-Role do gateway gắn (middleware "role").
 */
Route::prefix('menu')->group(function () {

    Route::get('/', [DishController::class, 'index']); // thực đơn = danh sách món

    // ===== /api/menu/restaurant =====
    Route::prefix('restaurant')->controller(RestaurantController::class)->group(function () {
        Route::get('/', 'show');
        Route::put('/', 'update')->middleware('role:manager,admin');
    });

    // ===== /api/menu/images/{path} – ảnh upload (vd: dishes/<uuid>.png) =====
    Route::get('images/{path}', [ImageController::class, 'show'])->where('path', '.*');

    // ===== /api/menu/categories =====
    Route::prefix('categories')->controller(CategoryController::class)->group(function () {
        Route::get('/', 'index');

        Route::middleware('role:manager,admin')->group(function () {
            Route::post('/', 'store');
            Route::put('{category}', 'update');
            Route::delete('{category}', 'destroy');
            Route::patch('{category}/visibility', 'updateVisibility');
            Route::post('{category}/image', 'uploadImage');
        });
    });

    // ===== /api/menu/dishes =====
    Route::prefix('dishes')->controller(DishController::class)->group(function () {
        Route::get('/', 'index');
        Route::get('{dish}', 'show');

        // Bếp cũng được đổi trạng thái và số suất (hết nguyên liệu, nấu thêm...)
        Route::middleware('role:manager,admin,kitchen')->group(function () {
            Route::patch('{dish}/status', 'updateStatus');
            Route::patch('{dish}/stock', 'updateStock');
        });

        Route::middleware('role:manager,admin')->group(function () {
            Route::post('/', 'store');
            Route::put('{dish}', 'update');
            Route::delete('{dish}', 'destroy');
            Route::patch('{dish}/price', 'updatePrice');
            Route::get('{dish}/price-history', 'priceHistory');
            Route::post('{dish}/image', 'uploadImage');
        });
    });
});
