<?php

namespace Database\Factories;

use App\Enums\RoleEnum;
use App\Enums\UserStatusEnum;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Tạo user giả cho test:
 *   User::factory()->create()                      → customer
 *   User::factory()->role(RoleEnum::ADMIN)->create()   → admin
 *   User::factory()->locked()->create()            → tài khoản bị khóa
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => '09'.fake()->unique()->numerify('########'),
            'password' => 'password',
            'role' => RoleEnum::CUSTOMER,
            'status' => UserStatusEnum::ACTIVE,
        ];
    }

    public function role(RoleEnum $role): static
    {
        return $this->state(fn () => ['role' => $role]);
    }

    public function locked(): static
    {
        return $this->state(fn () => ['status' => UserStatusEnum::LOCKED]);
    }
}
