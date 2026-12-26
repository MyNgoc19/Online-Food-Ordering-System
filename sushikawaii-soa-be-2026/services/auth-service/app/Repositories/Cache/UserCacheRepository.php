<?php

namespace App\Repositories\Cache;

use App\Enums\RoleEnum;
use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Repositories\Eloquent\UserRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

// Bọc ngoài UserRepository: SELECT lấy từ Redis, ghi xong thì xóa cache
class UserCacheRepository extends CacheRepository implements UserRepositoryInterface
{
    public function __construct(private UserRepository $db) {}

    public function search(array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->remember('users.search', [$filters, $perPage], fn () => $this->db->search($filters, $perPage));
    }

    public function activeUsers(?RoleEnum $role): Collection
    {
        return $this->remember('users.active', [$role?->value], fn () => $this->db->activeUsers($role));
    }

    public function create(array $data): User
    {
        return $this->write(fn () => $this->db->create($data));
    }

    public function update(User $user, array $data): User
    {
        return $this->write(fn () => $this->db->update($user, $data));
    }
}
