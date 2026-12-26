<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gateway đã kiểm tra token và gắn X-User-Role.
 * Dùng: ->middleware('role:manager,admin')
 */
class CheckRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $role = $request->header('X-User-Role');

        if (! $role) {
            return response()->json(['message' => 'Bạn chưa đăng nhập.'], 401);
        }

        if (! in_array($role, $roles, true)) {
            return response()->json(['message' => 'Bạn không có quyền truy cập.'], 403);
        }

        return $next($request);
    }
}