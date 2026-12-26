<?php

namespace App\Enums;

enum CouponDiscountType: string
{
    case Percentage = 'PERCENTAGE';
    case FixedAmount = 'FIXED_AMOUNT';

    public static function isPercentage(string $type): bool
    {
        return in_array($type, [
            self::Percentage->value,
            'PERCENT',
        ], true);
    }

    public static function isFixedAmount(string $type): bool
    {
        return in_array($type, [
            self::FixedAmount->value,
            'FIXED',
        ], true);
    }
}
