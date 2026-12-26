<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\GenericUser;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadGatewayHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

class AuthenticateWithAuthService
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();

        if (! is_string($token) || $token === '') {
            throw new AuthenticationException;
        }

        $authServiceUrl = config('services.auth.url');
        if (! is_string($authServiceUrl) || trim($authServiceUrl) === '') {
            throw new ServiceUnavailableHttpException(
                null,
                'Auth Service URL is not configured.'
            );
        }

        try {
            $response = Http::timeout(3)
                ->withToken($token)
                ->acceptJson()
                ->get(rtrim($authServiceUrl, '/').'/internal/verify');
        } catch (ConnectionException $exception) {
            throw new ServiceUnavailableHttpException(
                null,
                'Unable to connect to Auth Service.',
                $exception
            );
        }

        if ($response->unauthorized()) {
            throw new AuthenticationException;
        }

        if ($response->forbidden()) {
            throw new AuthorizationException(
                'The authenticated account is not allowed to continue.'
            );
        }

        if (! $response->successful()) {
            throw new ServiceUnavailableHttpException(
                null,
                'Auth Service could not verify the access token.'
            );
        }

        // auth-service trả theo khuôn chung { code, success, data: { id, role } } – vẫn đọc được kiểu cũ { id, role }
        $identity = $response->json('data') ?? $response->json();
        if (
            ! is_array($identity)
            || ! is_string($identity['id'] ?? null)
            || ! Str::isUuid($identity['id'])
            || ! is_string($identity['role'] ?? null)
        ) {
            throw new BadGatewayHttpException(
                'Auth Service returned an invalid user identity.'
            );
        }

        $user = new GenericUser([
            'id' => $identity['id'],
            'role' => $identity['role'],
        ]);
        $request->setUserResolver(static fn () => $user);

        return $next($request);
    }
}
