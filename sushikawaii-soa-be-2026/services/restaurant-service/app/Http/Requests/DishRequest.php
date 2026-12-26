<?php

namespace App\Http\Requests;

use App\Models\Dish;
use Illuminate\Validation\Rule;

/**
 * DÙNG CHUNG cho MỌI API món ăn – không cần mỗi API 1 file Request.
 * Trường nào bắt buộc tùy theo hàm controller đang chạy (xem REQUIRED):
 *   store        POST   /dishes               → category_id, name, price, stock
 *   update       PUT    /dishes/{id}          → không bắt buộc gì (gửi trường nào sửa trường đó)
 *   updatePrice  PATCH  /dishes/{id}/price    → price
 *   updateStatus PATCH  /dishes/{id}/status   → status
 *   updateStock  PATCH  /dishes/{id}/stock    → stock
 *   uploadImage  POST   /dishes/{id}/image    → image (file)
 * Hệ thống chỉ có 1 nhà hàng nên món không có restaurant_id.
 */
class DishRequest extends ApiRequest
{
    private const REQUIRED = [
        'store' => ['category_id', 'name', 'price', 'stock'],
        'updatePrice' => ['price'],
        'updateStatus' => ['status'],
        'updateStock' => ['stock'],
        'uploadImage' => ['image'],
    ];

    public function rules(): array
    {
        $action = $this->route()?->getActionMethod();

        // Upload ảnh: "image" là FILE (khác với các API khác "image" là đường dẫn)
        if ($action === 'uploadImage') {
            return ['image' => self::UPLOAD_RULE];
        }

        $rules = [
            'category_id' => ['integer', 'exists:categories,id'],
            'name' => ['string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'image' => self::IMAGE_RULE, // đường dẫn, vd: /images/dishes/sushi/sushi_1.jpg
            'price' => ['integer', 'min:1000', 'max:10000000'],
            'status' => [Rule::in(Dish::STATUSES)],
            'stock' => ['integer', 'min:0', 'max:999'], // số suất còn lại
            'is_featured' => ['boolean'],
            'rating' => ['nullable', 'numeric', 'min:1', 'max:5'], // 1–5 sao
        ];

        // Thêm "required" cho trường bắt buộc của API này, còn lại "sometimes" (gửi thì mới kiểm tra)
        $required = self::REQUIRED[$action] ?? [];
        foreach ($rules as $field => $fieldRules) {
            if (! in_array('nullable', $fieldRules, true)) {
                array_unshift($rules[$field], in_array($field, $required, true) ? 'required' : 'sometimes');
            }
        }

        return $rules;
    }

    public function attributes(): array
    {
        return [
            'category_id' => 'Danh mục',
            'name' => 'Tên món',
            'description' => 'Mô tả',
            'image' => 'Ảnh',
            'price' => 'Giá',
            'status' => 'Trạng thái',
            'stock' => 'Số suất',
            'is_featured' => 'Món nổi bật',
            'rating' => 'Đánh giá',
        ];
    }
}