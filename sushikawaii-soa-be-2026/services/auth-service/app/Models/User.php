<?php

namespace App\Models;

use App\Enums\RoleEnum;
use App\Enums\UserStatusEnum;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;

class User extends Authenticatable implements JWTSubject
{
    use HasFactory, HasUuids;

    // role và status KHÔNG có ở đây → người dùng không thể tự nâng quyền / tự mở khóa
    protected $fillable = ['name', 'email', 'phone', 'password'];

    // Giá trị mặc định khi tạo mới (giống default trong migration)
    protected $attributes = [
        'role' => 'customer',
        'status' => 'active',
    ];

    // Không bao giờ trả các cột này ra JSON
    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => RoleEnum::class,         // 'admin' trong DB ↔ RoleEnum::ADMIN trong code
            'status' => UserStatusEnum::class,
        ];
    }

    // $user->hasRole(RoleEnum::ADMIN, RoleEnum::MANAGER)
    public function hasRole(RoleEnum ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function isActive(): bool
    {
        return $this->status === UserStatusEnum::ACTIVE;
    }

    // ===== 2 hàm bắt buộc của JWTSubject (package jwt-auth) =====

    // Giá trị đưa vào claim "sub" của token → id user
    public function getJWTIdentifier(): mixed
    {
        return $this->getKey();
    }

    // Thông tin thêm nhét vào token
    public function getJWTCustomClaims(): array
    {
        return ['role' => $this->role->value];
    }
}
