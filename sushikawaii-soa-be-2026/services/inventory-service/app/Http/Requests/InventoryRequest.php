<?php

namespace App\Http\Requests;

use App\Enums\CountTypeEnum;
use App\Enums\LotStatusEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * VALIDATION dùng chung cho mọi API kho – chọn bộ luật theo hàm controller đang gọi.
 */
class InventoryRequest extends FormRequest
{
    public function rules(): array
    {
        $id = $this->route('id');
        $units = ['g', 'ml', 'cai'];

        return match ($this->route()->getActionMethod()) {
            // ===== Mặt hàng =====
            'items' => [
                'search' => ['nullable', 'string', 'max:100'],
                'active' => ['nullable', 'boolean'],
            ],
            'storeItem' => [
                'code' => ['required', 'string', 'max:30', 'unique:items,code'],
                'name' => ['required', 'string', 'max:255'],
                'unit' => ['required', Rule::in($units)],
                'min_stock' => ['sometimes', 'numeric', 'min:0'],
                'is_active' => ['sometimes', 'boolean'],
            ],
            'updateItem' => [
                'code' => ['sometimes', 'string', 'max:30', Rule::unique('items', 'code')->ignore($id)],
                'name' => ['sometimes', 'string', 'max:255'],
                'unit' => ['sometimes', Rule::in($units)],
                'min_stock' => ['sometimes', 'numeric', 'min:0'],
                'is_active' => ['sometimes', 'boolean'],
            ],

            // ===== Nhà cung cấp =====
            'suppliers' => ['active' => ['nullable', 'boolean']],
            'storeSupplier', 'updateSupplier' => [
                'code' => [$this->isMethod('post') ? 'required' : 'sometimes', 'string', 'max:30', Rule::unique('suppliers', 'code')->ignore($id)],
                'name' => [$this->isMethod('post') ? 'required' : 'sometimes', 'string', 'max:255'],
                'phone' => ['nullable', 'regex:/^0[0-9]{9,10}$/'],
                'address' => ['nullable', 'string', 'max:500'],
                'tax_code' => ['nullable', 'string', 'max:20'],
                'is_active' => ['sometimes', 'boolean'],
            ],

            // ===== Định mức: PUT /recipes/{dishId} { items: [{item_id, quantity}] } – gửi [] để xóa định mức
            'saveRecipe' => [
                'items' => ['present', 'array'],
                'items.*.item_id' => ['required', 'integer', 'distinct'],
                'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            ],

            // ===== Lô =====
            'lots' => [
                'item_id' => ['nullable', 'integer'],
                'status' => ['nullable', Rule::enum(LotStatusEnum::class)],
                'all' => ['nullable', 'boolean'],
            ],
            'receive' => [
                'item_id' => ['required', 'integer'],
                'supplier_id' => ['nullable', 'integer'],
                'supplier_lot_code' => ['nullable', 'string', 'max:50'],
                'quantity' => ['required', 'numeric', 'gt:0'],
                'unit_cost' => ['required', 'numeric', 'min:0'],
                'received_at' => ['nullable', 'date', 'before_or_equal:now'],
                'expiry_at' => ['required', 'date', 'after:'.($this->filled('received_at') ? 'received_at' : 'now')],
                'note' => ['nullable', 'string', 'max:255'],
            ],
            'waste', 'returnLot' => [
                'quantity' => ['required', 'numeric', 'gt:0'],
                'reason' => ['required', 'string', 'max:255'],
            ],

            'movements' => [
                'item_id' => ['nullable', 'integer'],
                'type' => ['nullable', Rule::enum(\App\Enums\MovementTypeEnum::class)],
                'from' => ['nullable', 'date'],
                'to' => ['nullable', 'date'],
                'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            ],

            // ===== Kiểm kê =====
            'counts' => [
                'item_id' => ['nullable', 'integer'],
                'shift_code' => ['nullable', 'string', 'max:30'],
                'count_type' => ['nullable', Rule::enum(CountTypeEnum::class)],
            ],
            'count' => [
                'count_type' => ['required', Rule::enum(CountTypeEnum::class)],
                'item_id' => ['required_if:count_type,SHIFT', 'nullable', 'integer', 'exists:items,id'],
                'shift_code' => ['required_if:count_type,SHIFT', 'nullable', 'string', 'max:30'],
                'lot_id' => ['required_if:count_type,PERIODIC', 'nullable', 'integer'],
                'counted_qty' => ['required', 'numeric', 'min:0'],
                'counted_at' => ['nullable', 'date', 'before_or_equal:now'],
                'note' => ['nullable', 'string', 'max:500'],
            ],

            // ===== Báo cáo =====
            'shrinkage' => [
                'from' => ['required', 'date'],
                'to' => ['required', 'date', 'after_or_equal:from'],
            ],

            // ===== Nội bộ: order-service gọi sau khi thanh toán thành công =====
            'deduct' => [
                'order_id' => ['required', 'string', 'max:50'],
                'items' => ['required', 'array', 'min:1'],
                'items.*.menu_item_id' => ['required', 'string', 'max:64'], // uuid hoặc số đều được
                'items.*.quantity' => ['required', 'integer', 'min:1'],
            ],

            default => [],
        };
    }

    public function messages(): array
    {
        return [
            'required' => ':attribute không được để trống.',
            'required_if' => ':attribute không được để trống.',
            'unique' => ':attribute đã tồn tại.',
            'numeric' => ':attribute phải là số.',
            'integer' => ':attribute phải là số nguyên.',
            'gt' => ':attribute phải lớn hơn 0.',
            'min' => ':attribute không được nhỏ hơn :min.',
            'in' => ':attribute không hợp lệ.',
            'enum' => ':attribute không hợp lệ.',
            'distinct' => 'Một nguyên liệu chỉ được khai báo 1 lần.',
            'expiry_at.after' => 'Hạn sử dụng phải sau thời điểm nhập.',
            'before_or_equal' => ':attribute không được ở tương lai.',
            'phone.regex' => 'Số điện thoại không hợp lệ.',
        ];
    }

    public function attributes(): array
    {
        return [
            'code' => 'Mã', 'name' => 'Tên', 'unit' => 'Đơn vị', 'min_stock' => 'Tồn tối thiểu',
            'item_id' => 'Mặt hàng', 'supplier_id' => 'Nhà cung cấp', 'lot_id' => 'Lô',
            'quantity' => 'Số lượng', 'unit_cost' => 'Giá vốn', 'received_at' => 'Thời điểm nhập',
            'expiry_at' => 'Hạn sử dụng', 'reason' => 'Lý do', 'status' => 'Trạng thái',
            'count_type' => 'Loại kiểm kê', 'shift_code' => 'Mã ca', 'counted_qty' => 'Số đếm',
            'counted_at' => 'Thời điểm đếm', 'from' => 'Từ ngày', 'to' => 'Đến ngày',
            'order_id' => 'Mã đơn', 'items' => 'Danh sách',
            'items.*.item_id' => 'Nguyên liệu', 'items.*.quantity' => 'Số lượng', 'items.*.menu_item_id' => 'Món',
        ];
    }
}
