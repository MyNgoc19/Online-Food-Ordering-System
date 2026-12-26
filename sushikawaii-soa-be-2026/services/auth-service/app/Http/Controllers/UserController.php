<?php

namespace App\Http\Controllers;

use App\Enums\RoleEnum;
use App\Enums\UserStatusEnum;
use App\Http\Requests\UserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\User\UserCommandService;
use App\Services\User\UserQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// CONTROLLER admin quản lý tài khoản: quyết định đi đâu – GET → UserQueryService | ghi → UserCommandService
class UserController extends Controller
{
    public function __construct(private UserQueryService $query, private UserCommandService $command) {}

    // GET /api/users?search=&role=&status=&page=
    public function index(Request $request): JsonResponse
    {
        $users = $this->query->searchUsers($request->only(['search', 'role', 'status', 'page']));

        return $this->sendSuccessPaginateResponse($users, UserResource::collection($users->items()));
    }

    // GET /api/users/{user}
    public function show(User $user): JsonResponse
    {
        return $this->sendSuccessResponse(new UserResource($user));
    }

    // POST /api/users – tạo tài khoản nhân viên
    public function store(UserRequest $request): JsonResponse
    {
        return $this->sendSuccessResponse(new UserResource($this->command->create($request->validated())), 201, true, 'Đã tạo tài khoản.');
    }

    // PUT /api/users/{user}/role
    public function updateRole(UserRequest $request, User $user): JsonResponse
    {
        $user = $this->command->changeRole($user, RoleEnum::from($request->validated('role')), $request->user());

        return $this->sendSuccessResponse(new UserResource($user), 200, true, 'Đã đổi quyền.');
    }

    // PATCH /api/users/{user}/status – khóa / mở khóa
    public function updateStatus(UserRequest $request, User $user): JsonResponse
    {
        $user = $this->command->changeStatus($user, UserStatusEnum::from($request->validated('status')), $request->user());

        return $this->sendSuccessResponse(new UserResource($user), 200, true, 'Đã cập nhật trạng thái.');
    }

    // GET /api/roles – 6 role lấy từ RoleEnum
    public function roles(): JsonResponse
    {
        return $this->sendSuccessResponse($this->query->roles());
    }
}
