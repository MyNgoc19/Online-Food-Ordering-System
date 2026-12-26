<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Tài khoản bị khóa thì token cũ cũng không dùng được nữa.
 * Gắn sẵn vào NHÓM "api" (bootstrap/app.php) nên route chỉ cần ghi auth:api, không phải thêm 'active'.
 * Request không có token (đăng nhập, đăng ký) → user = null → cho qua.
 */
class CheckActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->bearerToken() ? auth('api')->user() : null;

        if ($user && ! $user->isActive()) {
            throw new AccessDeniedHttpException('Tài khoản đã bị khóa.'); // → 403
        }

        return $next($request);
    }
}
