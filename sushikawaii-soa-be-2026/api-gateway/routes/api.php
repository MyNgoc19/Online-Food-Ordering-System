<?php

use App\Http\Controllers\ProxyController;
use App\Http\Middleware\VerifyToken;
use Illuminate\Support\Facades\Route;

// /api/{service}/... → kiểm tra token → chuyển tiếp sang service
Route::any('{service}/{path?}', ProxyController::class)
    ->where('path', '.*')
    ->middleware(VerifyToken::class);
