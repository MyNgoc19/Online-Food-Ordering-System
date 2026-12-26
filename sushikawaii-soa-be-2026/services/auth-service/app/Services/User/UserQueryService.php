<?php

namespace App\Services\User;

use App\Enums\RoleEnum;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * SERVICE tài khoản – PHÍA ĐỌC (CQRS Query): chỉ đọc, không bao giờ sửa dữ liệu.
 * Đọc qua UserRepositoryInterface → Laravel đưa UserCacheRepository → SELECT lấy từ Redis.
 * Phía GHI: UserCommandService (admin), AuthCommandService (người dùng tự làm).
 */
class UserQueryService
{
    private const PER_PAGE = 15;

    public function __construct(private UserRepositoryInterface $users) {}

    // Admin xem danh sách: ?search=&role=&status=&page=
    public function searchUsers(array $filters): LengthAwarePaginator
    {
        return $this->users->search($filters, self::PER_PAGE);
    }

    // Service khác xin danh sách tài khoản đang hoạt động, vd ?role=shipper
    public function activeUsers(?string $role): Collection
    {
        return $this->users->activeUsers(RoleEnum::tryFrom((string) $role));
    }

    // 6 role lấy thẳng từ enum, không cần bảng roles
    public function roles(): array
    {
        return RoleEnum::options();
    }
}
