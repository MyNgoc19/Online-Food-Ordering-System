<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Lớp cha cho các Request: thông báo lỗi tiếng Việt dùng chung.
 * Lớp con chỉ cần khai báo rules() và attributes() (tên trường tiếng Việt).
 */
abstract class ApiRequest extends FormRequest
{
    /**
     * Rule cho trường ảnh (dùng chung cho món ăn và danh mục).
     * Ảnh nằm trong public của FE → chỉ lưu ĐƯỜNG DẪN, vd: /images/dishes/sushi_1.jpg
     *   - bắt đầu bằng "/" (không nhận link ngoài http://...)
     *   - đuôi .jpg, .jpeg, .png hoặc .webp (không phân biệt hoa thường: .JPG, .PNG cũng được)
     *   - không chứa ".." (chặn đường dẫn kiểu /images/../../.env)
     */
    protected const IMAGE_RULE = [
        'nullable',
        'string',
        'max:255',
        'regex:/^\/[A-Za-z0-9_\-\/.]+\.(jpe?g|png|webp)$/i',
        'not_regex:/\.\./',
    ];

    /**
     * Rule cho FILE ảnh tải lên (multipart/form-data, trường "image").
     * Laravel đọc NỘI DUNG file để đoán loại → đổi đuôi file giả (.exe → .png) cũng bị chặn.
     */
    protected const UPLOAD_RULE = ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'];

    public function messages(): array
    {
        return [
            'required' => ':attribute không được để trống.',
            'string' => ':attribute phải là chuỗi ký tự.',
            'integer' => ':attribute phải là số nguyên.',
            'numeric' => ':attribute phải là số.',
            'boolean' => ':attribute không hợp lệ.',
            'min' => ':attribute tối thiểu là :min.',
            'max' => ':attribute tối đa là :max.',
            'unique' => ':attribute đã tồn tại.',
            'exists' => ':attribute không tồn tại.',
            'in' => ':attribute không hợp lệ.',
            'regex' => ':attribute không đúng định dạng.',
            'image.regex' => 'Ảnh phải là đường dẫn bắt đầu bằng "/" và có đuôi .jpg, .jpeg, .png hoặc .webp.',
            'image.not_regex' => 'Đường dẫn ảnh không hợp lệ.',
            'image.image' => 'Tệp tải lên phải là hình ảnh.',
            'image.mimes' => 'Hình ảnh phải có định dạng JPG, JPEG, PNG hoặc WEBP.',
            'image.max' => 'Dung lượng hình ảnh không được vượt quá 2 MB.',
            'image.uploaded' => 'Tải ảnh lên thất bại (có thể ảnh quá lớn).',
            'alpha_dash' => ':attribute chỉ gồm chữ không dấu, số, gạch ngang.',
        ];
    }

    // Trả lỗi 422 với message là lỗi đầu tiên (bỏ đuôi tiếng Anh "(and 2 more errors)")
}