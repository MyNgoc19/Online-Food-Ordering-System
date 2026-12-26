<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

abstract class Controller
{
    protected function successResponse(
        string $message,
        mixed $data = null,
        int $status = 200
    ): JsonResponse {
        $responseData = [
            'success' => true,
            'message' => $message,
            'data' => $data,
        ];

        return response()->json($responseData, $status);
    }
}
