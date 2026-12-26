<?php

namespace App\Repositories\Eloquent;

use App\Models\Delivery;
use App\Repositories\Contracts\DeliveryLogRepositoryInterface;

class DeliveryLogRepository implements DeliveryLogRepositoryInterface
{
    // firstOrCreate theo (trạng thái, thời điểm) → webhook gửi trùng không tạo thêm dòng
    public function save(Delivery $delivery, array $log): bool
    {
        $row = $delivery->logs()->firstOrCreate(
            ['ghn_status' => $log['ghn_status'] ?? null, 'happened_at' => $log['happened_at']],
            ['event' => $log['event'], 'message' => $log['message'] ?? null],
        );

        return $row->wasRecentlyCreated;
    }
}
