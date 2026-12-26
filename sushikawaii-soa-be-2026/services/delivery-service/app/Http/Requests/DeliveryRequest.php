<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;


class DeliveryRequest extends FormRequest
{
    public function rules(): array
    {
        return match ($this->route()->getActionMethod()) {
            // GET /api/deliveries/districts?province_id=
            'districts' => ['province_id' => ['required', 'integer']],

            // GET /api/deliveries/wards?district_id=
            'wards' => ['district_id' => ['required', 'integer']],

            // POST /api/deliveries/fee – khách xem phí ship trước khi đặt
            'fee' => [
                'to_district_id' => ['required', 'integer'],
                'to_ward_code' => ['required', 'string', 'max:20'],
                'portions' => ['required', 'integer', 'min:1', 'max:100'],
                'cod_amount' => ['sometimes', 'integer', 'min:0', 'max:50000000'],
            ],

            // POST /internal/deliveries – order-service tạo vận đơn
            'store' => [
                'order_id' => ['required', 'string', 'max:50'],
                'to_name' => ['required', 'string', 'max:255'],
                'to_phone' => ['required', 'regex:/^0[0-9]{9}$/'],
                'to_address' => ['required', 'string', 'max:255'],
                'to_ward_code' => ['required', 'string', 'max:20'],
                'to_ward_name' => ['required', 'string', 'max:255'],
                'to_district_id' => ['required', 'integer'],
                'to_district_name' => ['required', 'string', 'max:255'],
                'to_province_name' => ['required', 'string', 'max:255'],
                'cod_amount' => ['sometimes', 'integer', 'min:0', 'max:50000000'],
                'items' => ['required', 'array', 'min:1'],
                'items.*.name' => ['required', 'string', 'max:255'],
                'items.*.quantity' => ['required', 'integer', 'min:1'],
                'items.*.price' => ['required', 'integer', 'min:0'],
            ],

            // GET /api/deliveries – danh sách cho nhân viên
            'index' => [
                'status' => ['nullable', 'string', 'max:200'],
                'q' => ['nullable', 'string', 'max:100'],
                'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            ],

            // POST /internal/deliveries/{orderId}/cancel – lý do hủy (ghi vào delivery_logs)
            'cancel' => ['reason' => ['nullable', 'string', 'max:255']],

            // POST /api/deliveries/ghn/webhook – GHN gọi về
            'webhook' => [
                'OrderCode' => ['required', 'string'],
                'Type' => ['required', 'string'],
                'Time' => ['required', 'date'],
                'Status' => ['nullable', 'string'],
            ],

            default => [],
        };
    }

    public function messages(): array
    {
        return [
            'required' => ':attribute không được để trống.',
            'integer' => ':attribute phải là số nguyên.',
            'to_phone.regex' => 'Số điện thoại phải gồm 10 số, bắt đầu bằng 0.',
            'portions.min' => 'Giỏ hàng phải có ít nhất 1 suất.',
            'items.min' => 'Đơn phải có ít nhất 1 món.',
        ];
    }

    public function attributes(): array
    {
        return [
            'province_id' => 'Tỉnh / thành',
            'district_id' => 'Quận / huyện', //lấy danh sách phường/xã từ GHN.
            'to_district_id' => 'Quận / huyện', //tính phí hoặc tạo vận đơn GHN.
            'to_ward_code' => 'Phường / xã',
            'to_ward_name' => 'Tên phường / xã',
            'to_district_name' => 'Tên quận / huyện',
            'to_province_name' => 'Tên tỉnh / thành',
            'to_name' => 'Tên người nhận',
            'to_phone' => 'Số điện thoại',
            'to_address' => 'Địa chỉ',
            'portions' => 'Số suất',
            'order_id' => 'Mã đơn hàng',
            'items' => 'Danh sách món',
        ];
    }
}
