<?php

namespace App\Enums;

//Các trạng thái GHN mà nhà hàng theo dõi. GHN còn gửi nhiều trạng thái trung gian khác
enum GhnStatusEnum: string
{
    case READY_TO_PICK = 'ready_to_pick';
    case PICKING = 'picking';
    case PICKED = 'picked';
    case DELIVERING = 'delivering';
    case DELIVERED = 'delivered';
    case DELIVERY_FAIL = 'delivery_fail';
    case RETURNED = 'returned';
    case CANCEL = 'cancel';

    public function label(): string
    {
        return match ($this) {
            self::READY_TO_PICK => 'Chờ lấy hàng',
            self::PICKING => 'Đang đến lấy hàng',
            self::PICKED => 'Đã lấy hàng',
            self::DELIVERING => 'Đang giao hàng',
            self::DELIVERED => 'Giao thành công',
            self::DELIVERY_FAIL => 'Giao thất bại',
            self::RETURNED => 'Đã hoàn hàng',
            self::CANCEL => 'Đã hủy',
        };
    }

    // Trạng thái cuối – không đổi nữa
    public function isFinal(): bool
    {
        return in_array($this, [
            self::DELIVERED,
            self::RETURNED,
            self::CANCEL,
        ], true);
    }

    // Chỉ hủy được khi shipper CHƯA lấy hàng
    public function canCancel(): bool
    {
        return in_array($this, [
            self::READY_TO_PICK,
            self::PICKING,
        ], true);
    }

    public static function labelOf(string $status): string
    {
        return self::tryFrom($status)?->label() ?? $status;
    }
}
