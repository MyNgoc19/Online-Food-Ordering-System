<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Giống EnsureInternalService của order-service / payment-service:
 * API nội bộ chỉ cho service khác gọi, kèm "Authorization: Bearer <SERVICE_INTERNAL_TOKEN>".
 */
class EnsureInternalService
{
    public function handle(Request $request, Closure $next): Response
    {
        $configured = config('services.internal.token');
        $provided = $request->bearerToken();

        if (! is_string($configured) || $configured === '' || ! is_string($provided) || ! hash_equals($configured, $provided)) {
            throw new AccessDeniedHttpException('Internal service authorization is required.'); // → 403
        }

        return $next($request);
    }
}
