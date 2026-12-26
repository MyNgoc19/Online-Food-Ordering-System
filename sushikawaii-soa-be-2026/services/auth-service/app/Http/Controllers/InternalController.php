<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\User\UserQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// API cho gateway / service khác gọi trong mạng Docker (không mở ra ngoài)
class InternalController extends Controller
{
    public function __construct(private UserQueryService $query) {}

    // GET /internal/verify – gateway gửi token của client để hỏi "token này là ai?"
    public function verify(Request $request): JsonResponse
    {
        $user = $request->user();

        return $this->sendSuccessResponse(['id' => $user->id, 'role' => $user->role->value]);
    }

    // GET /internal/users/{user}
    public function showUser(User $user): JsonResponse
    {
        return $this->sendSuccessResponse(new UserResource($user));
    }

    // GET /internal/users?role=shipper – tài khoản đang hoạt động
    public function users(Request $request): JsonResponse
    {
        return $this->sendSuccessResponse(UserResource::collection($this->query->activeUsers($request->query('role'))));
    }
}
