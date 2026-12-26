<?php

namespace App\Enums;

enum DeliveryEventEnum: string
{
    case CREATED = 'CREATED';               // đã tạo vận đơn GHN
    case STATUS_CHANGED = 'STATUS_CHANGED'; // GHN báo đổi trạng thái (webhook)
    case CANCELLED = 'CANCELLED';           // nhà hàng hủy vận đơn
}
