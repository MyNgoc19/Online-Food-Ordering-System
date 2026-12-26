<?php

namespace App\Http\Middleware;

use App\Enums\RoleEnum;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Kiểm tra role – đứng SAU auth:api (đã biết user là ai). Cách dùng trong route:
 *   ->middleware(RoleEnum::middleware(RoleEnum::ADMIN))                    // = 'role:admin'
 *   ->middleware(RoleEnum::middleware(RoleEnum::MANAGER, RoleEnum::KITCHEN)) // = 'role:manager,kitchen'
 */
class CheckRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $allowed = array_map(fn (string $role) => RoleEnum::from($role), $roles); // chuỗi → enum

        if (! $request->user()?->hasRole(...$allowed)) {
            throw new AccessDeniedHttpException('Bạn không có quyền truy cập.'); // → ExceptionHandler trả 403
        }

        return $next($request);
    }
}
