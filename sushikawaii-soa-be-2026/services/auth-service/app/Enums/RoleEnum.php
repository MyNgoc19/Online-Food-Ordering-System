<?php

namespace App\Enums;

/**
 * 6 ROLE của hệ thống – dùng ENUM thay cho bảng roles / chuỗi gõ tay.
 *   - Gõ sai (vd RoleEnum::ADMNI) → PHP báo lỗi ngay, không lọt xuống DB.
 *   - Cột users.role lưu giá trị chuỗi ('admin'...), model cast ra enum.
 */
enum RoleEnum: string
{
    case CUSTOMER = 'customer';
    case MANAGER = 'manager';
    case KITCHEN = 'kitchen';
    case INVENTORY = 'inventory';
    case SHIPPER = 'shipper';
    case ADMIN = 'admin';

    // Tên hiển thị tiếng Việt
    public function label(): string
    {
        return match ($this) {
            self::CUSTOMER => 'Khách hàng',
            self::MANAGER => 'Quản lý',
            self::KITCHEN => 'Bếp',
            self::INVENTORY => 'Kho',
            self::SHIPPER => 'Giao hàng',
            self::ADMIN => 'Quản trị viên',
        };
    }

    // ['customer', 'manager', ...] – dùng cho validate Rule::enum / danh sách
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    // Danh sách cho FE: [{ code: 'admin', name: 'Quản trị viên' }, ...]
    public static function options(): array
    {
        return array_map(fn (self $role) => ['code' => $role->value, 'name' => $role->label()], self::cases());
    }

    // Viết middleware phân quyền cho route: RoleEnum::middleware(RoleEnum::ADMIN) → 'role:admin'
    public static function middleware(self ...$roles): string
    {
        return 'role:'.implode(',', array_map(fn (self $role) => $role->value, $roles));
    }
}
