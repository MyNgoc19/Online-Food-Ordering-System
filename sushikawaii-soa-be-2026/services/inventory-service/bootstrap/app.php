<?php

use App\Exceptions\ExceptionHandler;
use App\Http\Middleware\CheckRole;
use App\Http\Middleware\EnsureInternalService;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => CheckRole::class,
            'internal.service' => EnsureInternalService::class, // giống order-service / payment-service
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Mọi exception đi qua ExceptionHandler → tự render JSON (chỉ cần throw)
        $exceptions->render(function (\Throwable $e, Request $request) {
            return app(ExceptionHandler::class)->handle($e, $request);
        });
    })->create();
