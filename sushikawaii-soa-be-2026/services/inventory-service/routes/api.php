<?php

use App\Http\Controllers\CatalogController;
use App\Http\Controllers\InternalController;
use App\Http\Controllers\StockController;
use Illuminate\Support\Facades\Route;

/*
 * /api/ingredients/... – gateway chuyển tới inventory-service (prefix "ingredients" trong config/gateway.php)
 * Quyền:
 *   VIEW   = thủ kho, quản lý, admin, bếp  (xem, hủy hàng, kiểm kê)
 *   MANAGE = thủ kho, quản lý, admin       (danh mục, nhập lô, trả NCC, khóa lô, báo cáo)
 */
$view = 'role:inventory,manager,admin,kitchen';
$manage = 'role:inventory,manager,admin';

Route::prefix('ingredients')->group(function () use ($view, $manage) {

    Route::controller(CatalogController::class)->group(function () use ($view, $manage) {
        // Mặt hàng
        Route::get('items', 'items')->middleware($view);
        Route::post('items', 'storeItem')->middleware($manage);
        Route::put('items/{id}', 'updateItem')->whereNumber('id')->middleware($manage);

        // Nhà cung cấp
        Route::get('suppliers', 'suppliers')->middleware($manage);
        Route::post('suppliers', 'storeSupplier')->middleware($manage);
        Route::put('suppliers/{id}', 'updateSupplier')->whereNumber('id')->middleware($manage);

        // Định mức của món (dishId = menu_item_id bên order-service)
        Route::get('recipes', 'recipes')->middleware($view);
        Route::get('recipes/{dishId}', 'recipe')->where('dishId', '[A-Za-z0-9-]{1,64}')->middleware($view);
        Route::put('recipes/{dishId}', 'saveRecipe')->where('dishId', '[A-Za-z0-9-]{1,64}')->middleware($manage);
    });

    Route::controller(StockController::class)->group(function () use ($view, $manage) {
        // Lô
        Route::get('lots', 'lots')->middleware($view);
        Route::get('lots/{id}', 'showLot')->whereNumber('id')->middleware($view);
        Route::post('lots', 'receive')->middleware($manage);
        Route::post('lots/{id}/waste', 'waste')->whereNumber('id')->middleware($view);
        Route::post('lots/{id}/return', 'returnLot')->whereNumber('id')->middleware($manage);

        Route::get('movements', 'movements')->middleware($view); // sổ nhập / xuất

        // Kiểm kê
        Route::get('counts', 'counts')->middleware($view);
        Route::post('counts', 'count')->middleware($view);

        // Báo cáo / cảnh báo
        Route::get('reports/shrinkage', 'shrinkage')->middleware($manage);
        Route::get('alerts', 'alerts')->middleware($view);
    });
});

/*
 * API NỘI BỘ – đúng đường dẫn order-service đang gọi (OrderService::deductInventory):
 *   POST /api/v1/internal/inventory/deduct  { order_id, items: [{ menu_item_id, quantity }] }
 *   Header: Authorization: Bearer SERVICE_INTERNAL_TOKEN, Idempotency-Key: inventory-<order_id>
 * Gateway không có prefix "v1" → không gọi được từ bên ngoài.
 */
Route::prefix('v1/internal/inventory')->middleware('internal.service')->group(function () {
    Route::post('deduct', [InternalController::class, 'deduct']);
});
