<?php

namespace App\Enums;

enum CouponRedemptionStatus: string
{
    case Reserved = 'RESERVED';
    case Applied = 'APPLIED';
    case Released = 'RELEASED';
}
