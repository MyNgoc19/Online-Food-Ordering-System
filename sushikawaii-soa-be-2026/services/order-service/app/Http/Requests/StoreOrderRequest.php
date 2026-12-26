<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $validationRules = [
            'items' => ['sometimes', 'array', 'min:1'],
            'items.*.menu_item_id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100'],
            'delivery_address' => ['required', 'string', 'max:255'], // số nhà, tên đường
            // Địa chỉ theo mã GHN (lấy từ GET /api/deliveries/provinces | districts | wards)
            'to_ward_code' => ['required', 'string', 'max:20'],
            'to_ward_name' => ['required', 'string', 'max:255'],
            'to_district_id' => ['required', 'integer'],
            'to_district_name' => ['required', 'string', 'max:255'],
            'to_province_name' => ['required', 'string', 'max:255'],
            'recipient_name' => ['required', 'string', 'max:255'],
            'recipient_phone' => ['required', 'regex:/^0[0-9]{9}$/'], // delivery-service / GHN yêu cầu 10 số
            'note' => ['nullable', 'string', 'max:1000'],
            'coupon_code' => ['nullable', 'string', 'max:50'],
        ];

        return $validationRules;
    }
}
