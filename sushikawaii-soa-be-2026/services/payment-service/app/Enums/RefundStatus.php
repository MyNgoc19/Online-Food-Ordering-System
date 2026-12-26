<?php

namespace App\Enums;

enum RefundStatus: string
{
    case Requested = 'REQUESTED';
    case Processing = 'PROCESSING';
    case Succeeded = 'SUCCEEDED';
    case Failed = 'FAILED';
    case Unsupported = 'UNSUPPORTED';
    case ManualReview = 'MANUAL_REVIEW';
}
