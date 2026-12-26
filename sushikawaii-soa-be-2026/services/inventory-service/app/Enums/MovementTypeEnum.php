<?php

namespace App\Enums;

/**
 * Loại dòng trong sổ nhập / xuất (stock_movements). Mỗi loại có DẤU số lượng cố định:
 *   RECEIPT                   → luôn dương (+)
 *   SALE, WASTE, RETURN       → luôn âm (−)
 *   ADJUST                    → âm hoặc dương (chênh lệch kiểm kê)
 */
enum MovementTypeEnum: string
{
    case RECEIPT = 'RECEIPT';         // nhập lô mới
    case SALE = 'SALE';               // bếp nấu món → trừ theo định mức
    case WASTE = 'WASTE';             // hủy có lý do: hết hạn, hỏng, rơi
    case ADJUST = 'ADJUST';           // chênh lệch kiểm kê / điều chỉnh tay
    case RETURN = 'RETURN';           // trả hàng cho nhà cung cấp

    public function label(): string
    {
        return match ($this) {
            self::RECEIPT => 'Nhập kho',
            self::SALE => 'Xuất theo món bán',
            self::WASTE => 'Hủy hàng',
            self::ADJUST => 'Điều chỉnh kiểm kê',
            self::RETURN => 'Trả nhà cung cấp',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
