<?php

namespace Database\Seeders;

use App\Enums\RoleEnum;
use App\Models\User;
use Illuminate\Database\Seeder;

// Mỗi role 1 tài khoản: admin@gmail.com, manager@gmail.com... – mật khẩu: password
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $phone = 900000001;

        foreach (RoleEnum::cases() as $role) {
            $user = User::firstOrNew(['email' => "{$role->value}@gmail.com"]);
            $user->fill([
                'name' => $role->label(),
                'phone' => '0'.$phone++,
                'password' => '123456',
            ]);
            $user->role = $role;
            $user->save();
        }
    }
}
