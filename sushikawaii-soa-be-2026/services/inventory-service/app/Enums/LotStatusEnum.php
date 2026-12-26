<?php

namespace App\Enums;

enum LotStatusEnum: string
{
    case ACTIVE = 'ACTIVE';     // đang dùng, được trừ khi bán
    case DEPLETED = 'DEPLETED'; // đã hết (remaining = 0) – hệ thống tự chuyển

    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => 'Đang dùng',
            self::DEPLETED => 'Đã hết',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
