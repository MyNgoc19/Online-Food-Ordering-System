<?php

namespace App\Enums;

// Trạng thái tài khoản: đang dùng / bị khóa
enum UserStatusEnum: string
{
    case ACTIVE = 'active';
    case LOCKED = 'locked';

    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => 'Đang hoạt động',
            self::LOCKED => 'Đã khóa',
        };
    }
}
