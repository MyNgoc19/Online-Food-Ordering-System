<?php

namespace App\Http\Requests;

// PUT /api/menu/restaurant – sửa thông tin nhà hàng.
class RestaurantRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],    
            'address' => ['sometimes', 'required', 'string', 'max:255'],
            'phone' => ['nullable', 'regex:/^0[0-9]{9,10}$/'],
            'opening_hours' => ['nullable', 'string', 'max:100'],        
            'description' => ['nullable', 'string', 'max:2000'],
            'status' => ['sometimes', 'in:open,closed'],
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'Tên nhà hàng',
            'address' => 'Địa chỉ',
            'phone' => 'Số điện thoại',
            'opening_hours' => 'Giờ mở cửa',
            'description' => 'Mô tả',
            'status' => 'Trạng thái',
        ];
    }
}