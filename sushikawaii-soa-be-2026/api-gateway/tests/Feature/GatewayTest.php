<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Giả lập auth-service bằng Http::fake() để test gateway mà không cần chạy service thật.
 */
class GatewayTest extends TestCase
{
    public function test_public_route_is_forwarded_without_token(): void
    {
        Http::fake(['auth-service:8000/api/auth/login' => Http::response(['access_token' => 'abc'], 200)]);

        $this->postJson('/api/auth/login', ['email' => 'a@b.vn', 'password' => 'x'])
            ->assertOk()
            ->assertJsonPath('access_token', 'abc');

        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'http://auth-service:8000/api/auth/login'
            && $r['email'] === 'a@b.vn');
    }

    public function test_refresh_is_forwarded_without_verify(): void
    {
        Http::fake([
            'auth-service:8000/internal/verify' => Http::response(['message' => 'Token has expired'], 401),
            'auth-service:8000/api/auth/refresh' => Http::response(['access_token' => 'moi'], 200),
        ]);

        $this->postJson('/api/auth/refresh', [], ['Authorization' => 'Bearer token-het-han'])
            ->assertOk()
            ->assertJsonPath('access_token', 'moi');

        // Token hết hạn nhưng route public → vẫn chuyển sang auth-service kèm token để refresh
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/api/auth/refresh')
            && $r->hasHeader('Authorization', 'Bearer token-het-han'));
    }

    public function test_private_route_without_token_is_rejected(): void
    {
        Http::fake();

        $this->getJson('/api/auth/me')->assertStatus(401);
        Http::assertNothingSent();
    }

    public function test_invalid_token_is_rejected(): void
    {
        Http::fake(['auth-service:8000/internal/verify' => Http::response(['message' => 'Unauthenticated.'], 401)]);

        $this->getJson('/api/auth/me', ['Authorization' => 'Bearer sai'])->assertStatus(401);
    }

    public function test_valid_token_adds_user_headers_and_removes_fake_ones(): void
    {
        Http::fake([
            'auth-service:8000/internal/verify' => Http::response(['data' => ['id' => 'user-1', 'role' => 'kitchen']]),
            'auth-service:8000/api/users*' => Http::response(['data' => []]),
        ]);

        $this->getJson('/api/users?role=shipper', [
            'Authorization' => 'Bearer token-dung',
            'X-User-Role' => 'admin', // client cố giả mạo
        ])->assertOk();

        Http::assertSent(fn (HttpRequest $r) => str_starts_with($r->url(), 'http://auth-service:8000/api/users?role=shipper')
            && $r->header('X-User-Id') === ['user-1']
            && $r->header('X-User-Role') === ['kitchen']);
    }

    public function test_public_route_with_valid_token_gets_user_headers(): void
    {
        Http::fake([
            'auth-service:8000/internal/verify' => Http::response(['data' => ['id' => 'm-1', 'role' => 'manager']]),
            'restaurant-service:8000/*' => Http::response(['data' => []]),
        ]);

        // GET menu* là public, nhưng manager có token → vẫn phải gắn role
        $this->getJson('/api/menu/dishes/1/price-history', ['Authorization' => 'Bearer token-manager'])->assertOk();

        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'restaurant-service')
            && $r->header('X-User-Role') === ['manager']);
    }

    public function test_public_route_with_bad_token_continues_as_guest(): void
    {
        Http::fake([
            'auth-service:8000/internal/verify' => Http::response(['message' => 'Unauthenticated.'], 401),
            'restaurant-service:8000/*' => Http::response(['data' => []]),
        ]);

        $this->getJson('/api/menu/dishes', ['Authorization' => 'Bearer het-han'])->assertOk();

        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'restaurant-service')
            && ! $r->hasHeader('X-User-Role'));
    }

    public function test_unknown_service_returns_404(): void
    {
        Http::fake(['auth-service:8000/internal/verify' => Http::response(['data' => ['id' => 'u', 'role' => 'admin']])]);

        $this->getJson('/api/khong-ton-tai', ['Authorization' => 'Bearer x'])->assertNotFound();
    }

    public function test_service_down_returns_503(): void
    {
        Http::fake(['auth-service:8000/*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('down')]);

        $this->postJson('/api/auth/login', [])->assertStatus(503);
    }

    public function test_auth_down_public_route_still_works_as_guest(): void
    {
        Http::fake([
            'auth-service:8000/internal/verify' => fn () => throw new \Illuminate\Http\Client\ConnectionException('down'),
            'restaurant-service:8000/*' => Http::response(['data' => []]),
        ]);

        // Xem thực đơn: vẫn được, đi như khách (không gắn X-User-*)
        $this->withToken('abc')->getJson('/api/menu/categories')->assertOk();
        Http::assertSent(fn ($r) => str_contains($r->url(), 'restaurant-service') && ! $r->hasHeader('X-User-Id'));

        // Route cần đăng nhập: báo 503
        $this->withToken('abc')->getJson('/api/orders')->assertStatus(503);
    }
}