<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// Dữ liệu user trả cho client (không bao giờ có password)
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'role' => $this->role->value,        // 1 trong 6 giá trị của RoleEnum
            'role_name' => $this->role->label(), // tên tiếng Việt: Quản lý, Bếp...
            'status' => $this->status->value,    // active | locked
        ];
    }
}
