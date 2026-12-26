<?php

namespace App\Services\User;

use App\Enums\RoleEnum;
use App\Enums\UserStatusEnum;
use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;

// SERVICE tài khoản – PHÍA GHI (CQRS Command): admin tạo nhân viên, đổi role, khóa / mở khóa
class UserCommandService
{
    public function __construct(private UserRepositoryInterface $users) {}

    public function create(array $data): User
    {
        return $this->users->create([...$data, 'role' => RoleEnum::from($data['role'])]);
    }

    public function changeRole(User $user, RoleEnum $role, User $admin): User
    {
        $this->denySelf($user, $admin, 'Không thể tự đổi quyền của chính mình.');

        return $this->users->update($user, ['role' => $role]);
    }

    // Khóa → token cũ của người đó cũng bị chặn (middleware CheckActive)
    public function changeStatus(User $user, UserStatusEnum $status, User $admin): User
    {
        $this->denySelf($user, $admin, 'Không thể tự khóa tài khoản của mình.');

        return $this->users->update($user, ['status' => $status]);
    }

    // Quy tắc: admin không tự hạ quyền / tự khóa mình (tránh hệ thống mất admin)
    private function denySelf(User $user, User $admin, string $message): void
    {
        if ($user->is($admin)) {
            throw new \DomainException($message); // → 409
        }
    }
}
