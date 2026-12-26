<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Gateway đã kiểm tra token và gắn X-User-Role. Dùng: ->middleware('role:manager,admin')
 * Lỗi → throw, ExceptionHandler tự trả JSON.
 */
class CheckRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $role = $request->header('X-User-Role');

        if (! $role) {
            throw new AuthenticationException('Bạn chưa đăng nhập.');            // → 401
        }

        if (! in_array($role, $roles, true)) {
            throw new AccessDeniedHttpException('Bạn không có quyền truy cập.'); // → 403
        }

        return $next($request);
    }
}
