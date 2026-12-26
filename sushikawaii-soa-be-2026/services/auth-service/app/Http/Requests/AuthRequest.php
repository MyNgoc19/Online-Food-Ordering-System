<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * VALIDATION dùng chung cho mọi API /api/auth/... – chọn bộ luật theo hàm controller đang gọi
 * ($this->route()->getActionMethod()), nên 1 file thay cho 4 file Request riêng lẻ.
 */
class AuthRequest extends FormRequest
{
    public function rules(): array
    {
        return match ($this->route()->getActionMethod()) {
            // POST /api/auth/register
            'register' => [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'unique:users,email'],
                'phone' => ['required', 'regex:/^0[0-9]{9}$/', 'unique:users,phone'],
                'password' => ['required', 'string', 'min:6', 'confirmed'], // cần thêm password_confirmation
            ],

            // POST /api/auth/login
            'login' => [
                'email' => ['required', 'email'],
                'password' => ['required', 'string'],
            ],

            // PUT /api/auth/profile – chỉ sửa name, phone (sometimes: chỉ kiểm tra khi có gửi)
            'updateProfile' => [
                'name' => ['sometimes', 'required', 'string', 'max:255'],
                // unique nhưng bỏ qua chính user đang sửa (giữ SĐT cũ không bị báo trùng)
                'phone' => ['sometimes', 'required', 'regex:/^0[0-9]{9}$/', Rule::unique('users')->ignore($this->user()->id)],
            ],

            // PUT /api/auth/password
            'changePassword' => [
                'current_password' => ['required', 'current_password:api'], // rule có sẵn: so với mật khẩu hiện tại
                'password' => ['required', 'string', 'min:6', 'confirmed', 'different:current_password'],
            ],

            default => [],
        };
    }

    public function messages(): array
    {
        return [
            'required' => ':attribute không được để trống.',
            'email' => 'Email không đúng định dạng.',
            'unique' => ':attribute đã được sử dụng.',
            'phone.regex' => 'Số điện thoại phải gồm 10 số, bắt đầu bằng 0.',
            'min' => ':attribute phải có ít nhất :min ký tự.',
            'password.min' => 'Mật khẩu phải có ít nhất :min ký tự.',
            'confirmed' => 'Xác nhận :attribute không khớp.',
            'current_password' => 'Mật khẩu hiện tại không đúng.',
            'different' => 'Mật khẩu mới phải khác mật khẩu hiện tại.',
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'Họ tên',
            'email' => 'Email',
            'phone' => 'Số điện thoại',
            'password' => 'mật khẩu',
            'current_password' => 'Mật khẩu hiện tại',
        ];
    }
}