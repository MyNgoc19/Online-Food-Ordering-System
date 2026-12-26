<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureInternalService
{
    public function handle(Request $request, Closure $next): Response
    {
        $configuredToken = config('services.internal.token');
        $providedToken = $request->bearerToken();

        if (
            !is_string($configuredToken)
            || $configuredToken === ''
            || !is_string($providedToken)
            || !hash_equals($configuredToken, $providedToken)
        ) {
            throw new AuthorizationException('Internal service authorization is required.');
        }

        return $next($request);
    }
}
