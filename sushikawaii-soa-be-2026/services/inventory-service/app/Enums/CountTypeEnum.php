<?php

namespace App\Enums;

enum CountTypeEnum: string
{
    case SHIFT = 'SHIFT';       // kiểm theo ca: đếm theo MẶT HÀNG (lot_id NULL)
    case PERIODIC = 'PERIODIC'; // kiểm 10 ngày: đếm theo từng LÔ

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
