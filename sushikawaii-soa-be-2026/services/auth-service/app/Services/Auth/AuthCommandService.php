<?php

namespace App\Services\Auth;

use App\Enums\RoleEnum;
use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Validation\ValidationException;
use PHPOpenSourceSaver\JWTAuth\Exceptions\JWTException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * SERVICE xác thực – PHÍA GHI (CQRS Command): đăng ký / đăng nhập / token / hồ sơ của CHÍNH người dùng.
 * Token dùng guard "api" (driver jwt) khai báo trong config/auth.php.
 * Lỗi → chỉ cần throw, ExceptionHandler tự trả JSON.
 */
class AuthCommandService
{
    public function __construct(private UserRepositoryInterface $users) {}

    // Tự đăng ký → luôn là khách hàng, đăng nhập luôn
    public function register(array $data): array
    {
        $user = $this->users->create([...$data, 'role' => RoleEnum::CUSTOMER]);

        return $this->issueToken(auth('api')->login($user), $user);
    }

    public function login(array $credentials): array
    {
        // attempt(): tìm user theo email, so mật khẩu, đúng thì trả về JWT
        $token = auth('api')->attempt($credentials);
        if (! $token) {
            // 422 + lỗi gắn vào ô email → FE hiện ngay dưới ô nhập
            throw ValidationException::withMessages(['email' => 'Email hoặc mật khẩu không đúng.']);
        }

        $user = auth('api')->user();
        if (! $user->isActive()) {
            auth('api')->invalidate(); // đúng mật khẩu nhưng bị khóa → hủy token vừa tạo
            throw ValidationException::withMessages(['email' => 'Tài khoản đã bị khóa.']);
        }

        return $this->issueToken($token, $user);
    }

    // Đưa token hiện tại vào blacklist → không dùng / refresh được nữa
    public function logout(): void
    {
        auth('api')->logout();
    }

    /**
     * Đổi token cũ lấy token mới. Token cũ vẫn refresh được dù đã hết hạn (trong JWT_REFRESH_TTL).
     * Sau khi refresh, token cũ bị blacklist → mỗi token chỉ refresh được 1 lần.
     */
    public function refresh(): array
    {
        try {
            $token = auth('api')->refresh();
        } catch (JWTException) {
            // token sai, đã logout, đã refresh rồi, hoặc quá hạn refresh
            throw new AuthenticationException('Token không hợp lệ hoặc đã bị thu hồi, vui lòng đăng nhập lại.');
        }

        $user = auth('api')->setToken($token)->user();
        if (! $user || ! $user->isActive()) {
            auth('api')->invalidate();
            throw new AccessDeniedHttpException('Tài khoản đã bị khóa.');
        }

        return $this->issueToken($token, $user);
    }

    // Chỉ sửa name, phone (AuthRequest đã lọc)
    public function updateProfile(User $user, array $data): User
    {
        return $this->users->update($user, $data);
    }

    // Đổi mật khẩu → hủy token cũ, cấp token mới
    public function changePassword(User $user, string $password): array
    {
        $this->users->update($user, ['password' => $password]);
        auth('api')->invalidate();

        return $this->issueToken(auth('api')->login($user), $user);
    }

    // Gói token trả cho FE (dùng chung cho register / login / refresh / đổi mật khẩu)
    private function issueToken(string $token, User $user): array
    {
        return [
            'access_token' => $token,
            'token_type' => 'Bearer',
            'expires_in' => auth('api')->factory()->getTTL() * 60,
            'user' => $user,
        ];
    }
}
