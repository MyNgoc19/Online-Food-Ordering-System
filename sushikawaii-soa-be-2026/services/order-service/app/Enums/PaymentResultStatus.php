<?php

namespace App\Enums;

enum PaymentResultStatus: string
{
    case Paid = 'PAID';
    case Failed = 'FAILED';
}
