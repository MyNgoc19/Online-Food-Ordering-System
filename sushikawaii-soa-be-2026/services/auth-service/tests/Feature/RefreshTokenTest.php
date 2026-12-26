<?php

namespace Tests\Feature;

use App\Enums\UserStatusEnum;
use App\Models\User;

class RefreshTokenTest extends ApiTestCase
{
    public function test_refresh_returns_new_token_and_revokes_old_one(): void
    {
        $old = $this->login(User::factory()->create());

        $new = $this->api('POST', '/api/auth/refresh', [], $old)
            ->assertOk()
            ->assertJsonStructure(['data' => ['access_token', 'expires_in', 'user']])
            ->json('data.access_token');

        $this->assertNotSame($old, $new);
        $this->api('GET', '/api/auth/me', [], $new)->assertOk();
        $this->api('GET', '/api/auth/me', [], $old)->assertStatus(401);          // token cũ bị thu hồi
        $this->api('POST', '/api/auth/refresh', [], $old)->assertStatus(401);    // không refresh lại lần 2
    }

    public function test_expired_token_can_still_be_refreshed(): void
    {
        $token = $this->login(User::factory()->create());

        $this->travel(61)->minutes(); // quá JWT_TTL = 60 phút

        $this->api('GET', '/api/auth/me', [], $token)->assertStatus(401);       // hết hạn
        $this->api('POST', '/api/auth/refresh', [], $token)->assertOk();        // vẫn đổi được
    }

    public function test_cannot_refresh_after_refresh_ttl(): void
    {
        $token = $this->login(User::factory()->create());

        $this->travel(15)->days(); // quá JWT_REFRESH_TTL = 14 ngày

        $this->api('POST', '/api/auth/refresh', [], $token)->assertStatus(401);
    }

    public function test_logout_revokes_refresh(): void
    {
        $token = $this->login(User::factory()->create());

        $this->api('POST', '/api/auth/logout', [], $token)->assertOk();
        $this->api('POST', '/api/auth/refresh', [], $token)->assertStatus(401);
    }

    public function test_refresh_without_or_with_bad_token(): void
    {
        $this->api('POST', '/api/auth/refresh')->assertStatus(401);
        $this->api('POST', '/api/auth/refresh', [], 'token-sai')->assertStatus(401);
    }

    public function test_locked_user_cannot_refresh(): void
    {
        $user = User::factory()->create();
        $token = $this->login($user);

        $user->status = UserStatusEnum::LOCKED;
        $user->save();

        $this->api('POST', '/api/auth/refresh', [], $token)->assertStatus(403);
    }
}
