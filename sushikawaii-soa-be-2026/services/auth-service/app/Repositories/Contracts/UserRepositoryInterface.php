<?php

namespace App\Repositories\Contracts;

use App\Enums\RoleEnum;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * HỢP ĐỒNG cho kho tài khoản. Có 2 lớp cùng implements:
 *   - Eloquent\UserRepository   : đọc / ghi thẳng PostgreSQL
 *   - Cache\UserCacheRepository : bọc ngoài, SELECT lấy từ Redis, ghi xong thì xóa cache
 */
interface UserRepositoryInterface
{
    // ĐỌC
    public function search(array $filters, int $perPage): LengthAwarePaginator;

    public function activeUsers(?RoleEnum $role): Collection;

    // GHI
    public function create(array $data): User;

    public function update(User $user, array $data): User;
}
