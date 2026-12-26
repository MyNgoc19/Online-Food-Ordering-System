<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controller as BaseController;

/**
 * CONTROLLER GỐC – mọi controller kế thừa để trả response CÙNG 1 KHUÔN:
 *   { "code": 200, "success": true, "data": ..., "msg": "Success", "time": 1764577000 }
 * Controller con không viết response()->json(...) nữa, chỉ gọi sendSuccessResponse(...).
 */
class Controller extends BaseController
{
    public function sendSuccessResponse($data = [], $code = 200, $success = true, $msg = 'Success'): JsonResponse
    {
        return response()->json([
            'code' => $code,
            'success' => $success,
            'data' => $data,
            'msg' => $msg,
            'time' => time()
        ], $code);
    }

    public function sendErrorResponse($error = '', $code = 400, $extra = []): JsonResponse
    {
        $data = [
            'code'    => $code,
            'success' => false,
            'msg'     => $error,
            'data'    => null,
            'time'    => time()
        ];
        return response()->json($data, $code);
    }

    public function sendSuccessPaginateResponse(
        ?LengthAwarePaginator $paginator = null, $data = [], int $code = 200, bool $success = true, string $msg = 'Success'
    ): JsonResponse
    {
        return response()->json([
            'code' => $code,
            'success' => $success,
            'data' => $data,
            'meta' => [
                'current_page' => $paginator?->currentPage() ?: 1,
                'last_page' => $paginator?->lastPage() ?: 1,
                'per_page' => $paginator?->perPage() ?: 10,
                'total' => $paginator?->total() ?: 0,
            ],
            'msg' => $msg,
            'time' => now()->timestamp,
        ], $code);
    }

    protected function validPagination($perPage, $page): bool
    {
        $maxPerPage = (int) config('app.max_per_page', 100);
        return $perPage >= 1 && $perPage <= $maxPerPage && $page >= 1;
    }

    // ===== Riêng restaurant-service: phân quyền xem mục ẩn theo header gateway gắn =====

    // Nhân viên (header X-User-Role do gateway gắn) được xem cả món / danh mục đang ẩn
    protected function isStaff(Request $request): bool
    {
        return in_array($request->header('X-User-Role'), ['manager', 'admin', 'kitchen'], true);
    }

    // Nhân viên + gửi ?include_hidden=1 → hiện cả mục đang ẩn
    protected function showHidden(Request $request): bool
    {
        return $this->isStaff($request) && $request->boolean('include_hidden');
    }
}
