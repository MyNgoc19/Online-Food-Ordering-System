<?php

namespace App\Http\Requests;

use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * DÙNG CHUNG cho MỌI API danh mục:
 *   store            POST   /categories                  → name bắt buộc
 *   update           PUT    /categories/{id}             → gửi trường nào sửa trường đó
 *   updateVisibility PATCH  /categories/{id}/visibility  → hidden bắt buộc
 *   uploadImage      POST   /categories/{id}/image       → image (file)
 */
class CategoryRequest extends ApiRequest
{
    private const REQUIRED = [
        'store' => ['name'],
        'updateVisibility' => ['hidden'],
    ];

    // Thêm mới mà không nhập slug → tự tạo từ tên: "Đồ uống" → "do-uong"
    // (khi sửa tên thì giữ slug cũ để link /menu?category=... không bị hỏng)
    protected function prepareForValidation(): void
    {
        if ($this->isMethod('post') && $this->filled('name') && ! $this->filled('slug')) {
            $this->merge(['slug' => Str::slug($this->input('name'))]);
        }
    }

    public function rules(): array
    {
        $action = $this->route()?->getActionMethod();

        if ($action === 'uploadImage') {
            return ['image' => self::UPLOAD_RULE];
        }

        $id = $this->route('category')?->id; // khi sửa: bỏ qua chính nó lúc kiểm tra trùng
        $required = self::REQUIRED[$action] ?? [];
        $need = fn (string $field) => in_array($field, $required, true) ? 'required' : 'sometimes';

        return [
            'name' => [$need('name'), 'string', 'max:100', Rule::unique('categories', 'name')->ignore($id)],
            'slug' => ['sometimes', 'alpha_dash', 'max:100', Rule::unique('categories', 'slug')->ignore($id)],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'image' => self::IMAGE_RULE, // đường dẫn, vd: /images/categories/list_sushi.png
            'hidden' => [$need('hidden'), 'boolean'], // true = ẩn với khách
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'Tên danh mục',
            'slug' => 'Mã danh mục (slug)',
            'sort_order' => 'Thứ tự',
            'image' => 'Ảnh',
            'hidden' => 'Trạng thái ẩn',
        ];
    }
}