<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

class ExceptionHandler extends Exception
{
    public function handle(Throwable $e): JsonResponse
    {
        return $this->handleApiException($e);
    }

    private function handleApiException(Throwable $e): JsonResponse
    {
        if (
            $e instanceof AuthorizationException
            || $e instanceof AccessDeniedHttpException
        ) {
            return $this->jsonResponse('Forbidden', 403, $e);
        }

        if (
            $e instanceof AuthenticationException
        ) {
            return $this->jsonResponse('Unauthenticated', 401, $e);
        }

        if ($e instanceof NotFoundHttpException) {
            return $this->jsonResponse('Not Found', 404, $e);
        }

        if ($e instanceof \DomainException) {
            return $this->jsonResponse($e->getMessage(), 409, $e);
        }

        if ($e instanceof \ErrorException) {
            Log::emergency('Critical system error', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return $this->jsonResponse('Critical System Error', 500, $e);
        }

        // Nhập sai dữ liệu (FormRequest) → 422 kèm lỗi từng ô để FE tô đỏ đúng ô
        if ($e instanceof ValidationException) {
            return response()->json([
                'message' => $e->validator->errors()->first(),
                'errors' => $e->errors(),
            ], 422);
        }

        if (
            $e instanceof \UnexpectedValueException
            || $e instanceof \InvalidArgumentException
        ) {
            return $this->jsonResponse($e->getMessage(), 400, $e);
        }

        if (
            $e instanceof ThrottleRequestsException
            || $e instanceof HttpResponseException
        ) {
            return $this->jsonResponse($e->getMessage(), 429, $e);
        }

        if ($e instanceof QueryException) {
            return $this->jsonResponse($e->getMessage(), 500, $e);
        }

        $code = $e->getCode();
        $statusCode = !$code ? 500 : $code;
        Log::critical('Internal server error', [
            'message' => $e->getMessage(),
            'trace' => $e->getTrace(),
        ]);
        return $this->jsonResponse('Internal Server Error', $statusCode, $e);
    }

    private function jsonResponse(string $message, int $statusCode, Throwable $e): JsonResponse
    {
        $data = ['message' => $message];

        if (config('app.debug') && $e->getMessage()) {
            $data['error'] = $e->getMessage();
            $data['trace'] = $e->getTrace();
        }

        return response()->json($data, $statusCode);
    }
}
