<?php

use App\Exceptions\ExceptionHandler;
use App\Http\Middleware\CheckActive;
use App\Http\Middleware\CheckRole;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // /internal/... – chỉ gọi trong mạng Docker, gateway không mở ra ngoài
            Route::middleware('api')->prefix('internal')->group(base_path('routes/internal.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // "auth:api" KHÔNG cần đăng ký ở đây: guard "api" (driver jwt) đã khai báo trong config/auth.php
        $middleware->alias([
            'role' => CheckRole::class,
        ]);

        // Mọi request /api và /internal đều qua CheckActive → tài khoản bị khóa thì token cũ bị chặn
        $middleware->api(append: [CheckActive::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Mọi exception đi qua ExceptionHandler → tự render JSON (chỉ cần throw)
        $exceptions->render(function (\Throwable $e, Request $request) {
            return app(ExceptionHandler::class)->handle($e, $request);
        });
    })->create();
