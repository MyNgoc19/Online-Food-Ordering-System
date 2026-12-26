<?php

namespace App\Repositories\Eloquent;

use App\Enums\RoleEnum;
use App\Enums\UserStatusEnum;
use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

// REPOSITORY (DB) – chỉ làm việc với bảng users (SELECT / INSERT / UPDATE)
class UserRepository implements UserRepositoryInterface
{
    /**
     * Danh sách tài khoản cho admin, có phân trang.
     * $filters: search (tên / email / SĐT), role, status, page
     */
    public function search(array $filters, int $perPage): LengthAwarePaginator
    {
        return User::query()
            ->when($filters['search'] ?? null, fn (Builder $query, $search) => $query->where(fn (Builder $q) => $q
                ->whereLike('name', "%{$search}%")
                ->orWhereLike('email', "%{$search}%")
                ->orWhereLike('phone', "%{$search}%")))
            ->when($filters['role'] ?? null, fn (Builder $query, $role) => $query->where('role', $role))
            ->when($filters['status'] ?? null, fn (Builder $query, $status) => $query->where('status', $status))
            ->latest()
            ->paginate($perPage, ['*'], 'page', $filters['page'] ?? 1);
    }

    // Tài khoản đang hoạt động (vd: danh sách shipper để giao đơn)
    public function activeUsers(?RoleEnum $role): Collection
    {
        return User::query()
            ->where('status', UserStatusEnum::ACTIVE)
            ->when($role, fn (Builder $query, RoleEnum $role) => $query->where('role', $role))
            ->orderBy('name')
            ->get();
    }

    public function create(array $data): User
    {
        $user = new User;
        $user->forceFill($data)->save(); // forceFill: repository được phép ghi cả role / status

        return $user;
    }

    // Sửa các cột trong $data (dùng chung cho hồ sơ, mật khẩu, role, trạng thái)
    public function update(User $user, array $data): User
    {
        $user->forceFill($data)->save();

        return $user;
    }
}
