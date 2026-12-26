<?php

namespace App\Repositories\Contracts;

use App\Models\Delivery;

// Bảng delivery_logs 
interface DeliveryLogRepositoryInterface
{
    // Ghi 1 dòng nhật ký. Trả false nếu dòng này ĐÃ CÓ (GHN gửi trùng webhook)
    public function save(Delivery $delivery, array $log): bool;
}
