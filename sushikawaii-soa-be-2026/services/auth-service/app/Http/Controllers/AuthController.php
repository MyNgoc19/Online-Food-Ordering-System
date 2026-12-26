<?php

namespace App\Http\Controllers;

use App\Http\Requests\AuthRequest;
use App\Http\Resources\UserResource;
use App\Services\Auth\AuthCommandService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// CONTROLLER /api/auth/...: quyết định đi đâu → AuthCommandService (không truy vấn ở đây)
class AuthController extends Controller
{
    public function __construct(private AuthCommandService $command) {}

    // POST /api/auth/register – tự đăng ký luôn là khách hàng
    public function register(AuthRequest $request): JsonResponse
    {
        return $this->tokenResponse($this->command->register($request->validated()), 201, 'Đăng ký thành công.');
    }

    // POST /api/auth/login
    public function login(AuthRequest $request): JsonResponse
    {
        return $this->tokenResponse($this->command->login($request->validated()), 200, 'Đăng nhập thành công.');
    }

    // POST /api/auth/logout – token hiện tại vào blacklist
    public function logout(): JsonResponse
    {
        $this->command->logout();

        return $this->sendSuccessResponse(null, 200, true, 'Đăng xuất thành công.');
    }

    // POST /api/auth/refresh – đổi token cũ (kể cả đã hết hạn) lấy token mới
    public function refresh(): JsonResponse
    {
        return $this->tokenResponse($this->command->refresh());
    }

    // GET /api/auth/me
    public function me(Request $request): JsonResponse
    {
        return $this->sendSuccessResponse(new UserResource($request->user()));
    }

    // PUT /api/auth/profile – chỉ sửa name, phone
    public function updateProfile(AuthRequest $request): JsonResponse
    {
        $user = $this->command->updateProfile($request->user(), $request->validated());

        return $this->sendSuccessResponse(new UserResource($user), 200, true, 'Đã cập nhật hồ sơ.');
    }

    // PUT /api/auth/password – đổi mật khẩu, nhận token mới
    public function changePassword(AuthRequest $request): JsonResponse
    {
        $result = $this->command->changePassword($request->user(), $request->validated('password'));

        return $this->tokenResponse($result, 200, 'Đã đổi mật khẩu.');
    }

    // Token + thông tin user (dùng chung cho register / login / refresh / đổi mật khẩu)
    private function tokenResponse(array $result, int $code = 200, string $msg = 'Success'): JsonResponse
    {
        return $this->sendSuccessResponse([...$result, 'user' => new UserResource($result['user'])], $code, true, $msg);
    }
}
