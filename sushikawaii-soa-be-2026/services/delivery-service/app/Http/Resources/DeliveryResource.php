<?php

namespace App\Http\Resources;

use App\Enums\GhnStatusEnum;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// Dữ liệu đơn giao trả cho client
class DeliveryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'order_id' => $this->order_id,
            'ghn_order_code' => $this->ghn_order_code,
            'status' => $this->status,
            'status_label' => GhnStatusEnum::labelOf($this->status),
            'fee' => $this->fee,
            'cod_amount' => $this->cod_amount,
            'expected_delivery_time' => $this->expected_delivery_time?->toIso8601String(),
            'receiver' => [
                'name' => $this->to_name,
                'phone' => $this->to_phone,
                'address' => "{$this->to_address}, {$this->to_ward_name}, {$this->to_district_name}, {$this->to_province_name}",
            ],
            'shipper' => $this->shipper_name ? ['name' => $this->shipper_name, 'phone' => $this->shipper_phone] : null,
            
            //Lịch sử đơn hàng (delivery_logs)
            'logs' => $this->whenLoaded('logs', fn () => $this->logs->map(fn ($log) => [
                'event' => $log->event,
                'status' => $log->ghn_status,
                'status_label' => $log->ghn_status ? GhnStatusEnum::labelOf($log->ghn_status) : null,
                'message' => $log->message,
                'at' => $log->happened_at->toIso8601String(),
            ])),
        ];
    }
}
