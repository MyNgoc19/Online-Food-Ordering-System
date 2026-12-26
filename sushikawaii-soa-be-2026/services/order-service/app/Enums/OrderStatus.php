<?php

namespace App\Enums;

enum OrderStatus: string
{
    case PendingPayment = 'PENDING_PAYMENT';
    case Confirmed = 'CONFIRMED';
    case Preparing = 'PREPARING';
    case Ready = 'READY';
    case Completed = 'COMPLETED';
    case Cancelled = 'CANCELLED';

    /**
     * @return list<self>
     */
    public function allowedNextStatuses(): array
    {
        return match ($this) {
            self::PendingPayment => [self::Confirmed, self::Cancelled],
            self::Confirmed => [self::Preparing, self::Cancelled],
            self::Preparing => [self::Ready, self::Cancelled],
            self::Ready => [self::Completed],
            self::Completed, self::Cancelled => [],
        };
    }

    /**
     * @return list<string>
     */
    public static function customerCancellableValues(): array
    {
        return [
            self::PendingPayment->value,
            self::Confirmed->value,
        ];
    }

    /**
     * @return list<string>
     */
    public static function transitionValues(): array
    {
        return [
            ...array_map(
                static fn (self $status): string => $status->value,
                [
                    self::Confirmed,
                    self::Preparing,
                    self::Ready,
                    self::Completed,
                    self::Cancelled,
                ]
            ),
        ];
    }

    /**
     * @return list<string>
     */
    public static function paymentConfirmedValues(): array
    {
        return [
            self::Confirmed->value,
            self::Preparing->value,
            self::Ready->value,
            self::Completed->value,
        ];
    }
}
