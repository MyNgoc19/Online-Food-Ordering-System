<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chặn theo vai trò – dùng SAU auth.jwt (user đã có "role" do auth-service trả về).
 * Vd: ->middleware('role:manager,admin,kitchen')
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        if (! in_array($request->user()?->role, $roles, true)) {
            throw new AuthorizationException('Bạn không có quyền truy cập.');
        }

        return $next($request);
    }
}
