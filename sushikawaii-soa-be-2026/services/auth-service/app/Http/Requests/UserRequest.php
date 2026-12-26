<?php

namespace App\Http\Requests;

use App\Enums\RoleEnum;
use App\Enums\UserStatusEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * VALIDATION dùng chung cho API quản lý tài khoản (admin) /api/users/... – chọn bộ luật theo hàm controller.
 * Role / status kiểm tra bằng Rule::enum → chỉ nhận đúng giá trị có trong RoleEnum / UserStatusEnum.
 */
class UserRequest extends FormRequest
{
    public function rules(): array
    {
        return match ($this->route()->getActionMethod()) {
            // POST /api/users – admin tạo tài khoản nhân viên
            'store' => [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'unique:users,email'],
                'phone' => ['required', 'regex:/^0[0-9]{9}$/', 'unique:users,phone'],
                'password' => ['required', 'string', 'min:6'],
                'role' => ['required', Rule::enum(RoleEnum::class)],
            ],

            // PUT /api/users/{user}/role
            'updateRole' => [
                'role' => ['required', Rule::enum(RoleEnum::class)],
            ],

            // PATCH /api/users/{user}/status
            'updateStatus' => [
                'status' => ['required', Rule::enum(UserStatusEnum::class)],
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
            'role.enum' => 'Role phải là một trong: '.implode(', ', RoleEnum::values()).'.',
            'status.enum' => 'Trạng thái chỉ được là active hoặc locked.',
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'Họ tên',
            'email' => 'Email',
            'phone' => 'Số điện thoại',
            'password' => 'Mật khẩu',
            'role' => 'Role',
            'status' => 'Trạng thái',
        ];
    }
}