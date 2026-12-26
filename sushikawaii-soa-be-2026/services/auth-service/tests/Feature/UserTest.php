<?php

namespace Tests\Feature;

use App\Enums\RoleEnum;
use App\Models\User;
use Illuminate\Support\Str;

class UserTest extends ApiTestCase
{
    public function test_only_admin_can_manage_users(): void
    {
        $token = $this->login(User::factory()->role(RoleEnum::MANAGER)->create());

        $this->api('GET', '/api/users', [], $token)->assertStatus(403);
        $this->api('GET', '/api/roles', [], $token)->assertStatus(403);
    }

    public function test_admin_list_and_filter_users(): void
    {
        $token = $this->login(User::factory()->role(RoleEnum::ADMIN)->create());
        User::factory()->count(2)->create();
        User::factory()->role(RoleEnum::SHIPPER)->create(['name' => 'Shipper Tèo']);

        $this->api('GET', '/api/users', [], $token)->assertOk()->assertJsonPath('meta.total', 4);

        $this->api('GET', '/api/users?role=shipper', [], $token)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Shipper Tèo');

        $this->api('GET', '/api/users?search=Tèo', [], $token)->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_admin_show_user(): void
    {
        $token = $this->login(User::factory()->role(RoleEnum::ADMIN)->create());
        $user = User::factory()->create();

        $this->api('GET', "/api/users/{$user->id}", [], $token)->assertOk()->assertJsonPath('data.id', $user->id);
        $this->api('GET', '/api/users/'.Str::uuid(), [], $token)->assertNotFound();
        $this->api('GET', '/api/users/abc', [], $token)->assertNotFound();
    }

    public function test_admin_create_staff(): void
    {
        $token = $this->login(User::factory()->role(RoleEnum::ADMIN)->create());

        $this->api('POST', '/api/users', [
            'name' => 'Bếp 1',
            'email' => 'bep1@example.com',
            'phone' => '0911111111',
            'password' => 'secret123',
            'role' => 'kitchen',
        ], $token)->assertCreated()->assertJsonPath('data.role', 'kitchen');

        $this->api('POST', '/api/users', [
            'name' => 'X', 'email' => 'x@example.com', 'phone' => '0922222222',
            'password' => 'secret123', 'role' => 'boss',
        ], $token)->assertStatus(422)->assertJsonValidationErrors('role');
    }

    public function test_admin_change_role(): void
    {
        $token = $this->login(User::factory()->role(RoleEnum::ADMIN)->create());
        $user = User::factory()->create();

        $this->api('PUT', "/api/users/{$user->id}/role", ['role' => 'shipper'], $token)
            ->assertOk()
            ->assertJsonPath('data.role', 'shipper');
    }

    public function test_admin_cannot_change_own_role_or_lock_self(): void
    {
        $admin = User::factory()->role(RoleEnum::ADMIN)->create();
        $token = $this->login($admin);

        // vi phạm quy tắc nghiệp vụ → \DomainException → 409
        $this->api('PUT', "/api/users/{$admin->id}/role", ['role' => 'customer'], $token)
            ->assertStatus(409)->assertJsonPath('message', 'Không thể tự đổi quyền của chính mình.');
        $this->api('PATCH', "/api/users/{$admin->id}/status", ['status' => 'locked'], $token)->assertStatus(409);
    }

    public function test_lock_and_unlock_user(): void
    {
        $adminToken = $this->login(User::factory()->role(RoleEnum::ADMIN)->create());
        $user = User::factory()->create();
        $userToken = $this->login($user);

        $this->api('PATCH', "/api/users/{$user->id}/status", ['status' => 'locked'], $adminToken)
            ->assertOk()
            ->assertJsonPath('data.status', 'locked');

        $this->api('GET', '/api/auth/me', [], $userToken)->assertStatus(403);           // token cũ bị chặn
        $this->api('POST', '/api/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertStatus(422);                                                        // không đăng nhập được

        $this->api('PATCH', "/api/users/{$user->id}/status", ['status' => 'active'], $adminToken)->assertOk();
        $this->login($user);                                                            // mở khóa → đăng nhập lại được
    }

    public function test_roles_list(): void
    {
        $token = $this->login(User::factory()->role(RoleEnum::ADMIN)->create());

        $this->api('GET', '/api/roles', [], $token)->assertOk()->assertJsonCount(6, 'data');
    }
}
