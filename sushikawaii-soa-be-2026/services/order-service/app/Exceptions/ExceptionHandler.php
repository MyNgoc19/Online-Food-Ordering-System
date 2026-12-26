<?php

namespace App\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class ExceptionHandler
{
    public function render(Throwable $exception): JsonResponse
    {
        if ($exception instanceof ValidationException) {
            return response()->json([
                'success' => false,
                'message' => 'The given data was invalid.',
                'data' => null,
                'errors' => $exception->errors(),
            ], $exception->status);
        }

        if ($exception instanceof AuthenticationException) {
            return $this->errorResponse('Unauthenticated.', 401);
        }

        if (
            $exception instanceof AuthorizationException
            || ($exception instanceof HttpExceptionInterface
                && $exception->getStatusCode() === 403)
        ) {
            return $this->errorResponse('Forbidden.', 403);
        }

        if ($exception instanceof HttpExceptionInterface) {
            $status = $exception->getStatusCode();
            // 503 là câu do mình tự viết ("Unable to connect to Payment Service.") → cho hiện, không lộ gì nhạy cảm
            $message = $status >= 500 && $status !== 503
                ? 'Server Error.'
                : ($exception->getMessage() ?: 'Request failed.');

            return $this->errorResponse($message, $status);
        }

        if ($exception instanceof \DomainException) {
            return $this->errorResponse($exception->getMessage(), 409);
        }

        if ($exception instanceof \InvalidArgumentException) {
            return $this->errorResponse($exception->getMessage(), 400);
        }

        return $this->errorResponse('Internal Server Error.', 500);
    }

    private function errorResponse(string $message, int $status): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
            'data' => null,
        ], $status);
    }
}
