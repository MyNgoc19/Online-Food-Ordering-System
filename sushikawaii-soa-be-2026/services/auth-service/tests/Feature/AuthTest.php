<?php

namespace Tests\Feature;

use App\Models\User;

class AuthTest extends ApiTestCase
{
    public function test_register_always_creates_customer(): void
    {
        $this->api('POST', '/api/auth/register', [
            'name' => 'Nguyễn Văn A',
            'email' => 'a@example.com',
            'phone' => '0912345678',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'role' => 'admin', // cố tình gửi role → phải bị bỏ qua
        ])->assertCreated()
            ->assertJsonPath('data.user.role', 'customer')
            ->assertJsonStructure(['code', 'success', 'msg', 'time', 'data' => ['access_token', 'token_type', 'expires_in', 'user']]);

        $this->assertDatabaseHas('users', ['email' => 'a@example.com']);
    }

    public function test_register_validation(): void
    {
        User::factory()->create(['email' => 'a@example.com']);

        $this->api('POST', '/api/auth/register', ['email' => 'a@example.com'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'email', 'phone', 'password']);
    }

    public function test_login_success(): void
    {
        $user = User::factory()->create();

        $this->api('POST', '/api/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.token_type', 'Bearer');
    }

    public function test_login_wrong_password(): void
    {
        $user = User::factory()->create();

        // 422 + lỗi gắn ở ô email → FE hiện ngay dưới ô nhập
        $this->api('POST', '/api/auth/login', ['email' => $user->email, 'password' => 'sai'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email' => 'Email hoặc mật khẩu không đúng.']);
    }

    public function test_locked_user_cannot_login(): void
    {
        $user = User::factory()->locked()->create();

        $this->api('POST', '/api/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email' => 'Tài khoản đã bị khóa.']);
    }

    public function test_me_needs_token(): void
    {
        $this->api('GET', '/api/auth/me')->assertStatus(401);
        $this->api('GET', '/api/auth/me', [], 'token-sai')->assertStatus(401);
    }

    public function test_me_returns_current_user(): void
    {
        $user = User::factory()->create();
        $token = $this->login($user);

        $this->api('GET', '/api/auth/me', [], $token)
            ->assertOk()
            ->assertJsonPath('data.email', $user->email)
            ->assertJsonMissingPath('data.password');
    }

    public function test_logout_makes_token_unusable(): void
    {
        $token = $this->login(User::factory()->create());

        $this->api('POST', '/api/auth/logout', [], $token)->assertOk();
        $this->api('GET', '/api/auth/me', [], $token)->assertStatus(401);
    }

    public function test_update_profile_cannot_change_email_or_role(): void
    {
        $user = User::factory()->create();
        $token = $this->login($user);

        $this->api('PUT', '/api/auth/profile', [
            'name' => 'Tên mới',
            'phone' => '0987654321',
            'email' => 'khac@example.com',
            'role' => 'admin',
        ], $token)->assertOk()
            ->assertJsonPath('data.name', 'Tên mới')
            ->assertJsonPath('data.phone', '0987654321')
            ->assertJsonPath('data.email', $user->email)
            ->assertJsonPath('data.role', 'customer');
    }

    public function test_change_password(): void
    {
        $user = User::factory()->create();
        $token = $this->login($user);

        $this->api('PUT', '/api/auth/password', [
            'current_password' => 'sai',
            'password' => 'newpass123',
            'password_confirmation' => 'newpass123',
        ], $token)->assertStatus(422);

        $newToken = $this->api('PUT', '/api/auth/password', [
            'current_password' => 'password',
            'password' => 'newpass123',
            'password_confirmation' => 'newpass123',
        ], $token)->assertOk()->json('data.access_token');

        $this->api('GET', '/api/auth/me', [], $token)->assertStatus(401);   // token cũ bị hủy
        $this->api('GET', '/api/auth/me', [], $newToken)->assertOk();       // token mới dùng được
        $this->login($user, 'newpass123');                                  // đăng nhập bằng mật khẩu mới
    }

    public function test_password_needs_at_least_6_characters(): void
    {
        $data = ['name' => 'Khách', 'email' => 'six@gmail.com', 'phone' => '0911111111'];

        // 5 ký tự → bị từ chối, báo lỗi ở ô password
        $this->api('POST', '/api/auth/register', [...$data, 'password' => '12345', 'password_confirmation' => '12345'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['password' => 'Mật khẩu phải có ít nhất 6 ký tự.']);

        // 6 ký tự → đăng ký được, đăng nhập được
        $this->api('POST', '/api/auth/register', [...$data, 'password' => '123456', 'password_confirmation' => '123456'])
            ->assertCreated();
        $this->api('POST', '/api/auth/login', ['email' => 'six@gmail.com', 'password' => '123456'])->assertOk();
    }
}