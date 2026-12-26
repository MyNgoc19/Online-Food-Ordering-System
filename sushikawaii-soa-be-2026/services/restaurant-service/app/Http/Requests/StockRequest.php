<?php

namespace App\Http\Requests;

/**
 * VALIDATION cho API nội bộ giữ / trả suất:
 *   POST /internal/dishes/reserve   body: { "items": [{ "id": 1, "qty": 2 }, ...] }
 *   POST /internal/dishes/release   (cùng body)
 */
class StockRequest extends ApiRequest
{
    public function rules(): array
    {
        $orderId = ['order_id' => ['required', 'string', 'max:50']];

        return match ($this->route()->getActionMethod()) {
            // POST /internal/dishes/reserve { order_id, items: [{id, qty}] }
            'reserve' => [
                ...$orderId,
                'items' => ['required', 'array', 'max:100'],
                'items.*.id' => ['required', 'integer'],
                'items.*.qty' => ['required', 'integer', 'min:1', 'max:100'],
            ],
            // POST /internal/dishes/release { order_id } – trả đúng số đã giữ của đơn
            'release' => $orderId,
            // POST /internal/dishes/lookup { ids: [1, 2] }
            'lookup' => [
                'ids' => ['required', 'array', 'max:100'],
                'ids.*' => ['integer'],
            ],
            default => [],
        };
    }

    public function attributes(): array
    {
        return [
            'order_id' => 'Mã đơn hàng',
            'ids' => 'Danh sách món',
            'items' => 'Danh sách món',
            'items.*.id' => 'Mã món',
            'items.*.qty' => 'Số suất',
        ];
    }
}
