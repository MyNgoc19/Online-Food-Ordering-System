<?php

namespace Tests\Feature;

use App\Enums\RoleEnum;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Role / status là ENUM + danh sách tài khoản có CACHE (test dùng cache "array" thay Redis).
 */
class EnumAndCacheTest extends ApiTestCase
{
    private function countQueries(callable $fn): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $fn();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    public function test_role_is_cast_to_enum(): void
    {
        $user = User::factory()->role(RoleEnum::SHIPPER)->create();

        $this->assertSame(RoleEnum::SHIPPER, $user->fresh()->role);
        $this->assertTrue($user->hasRole(RoleEnum::SHIPPER, RoleEnum::KITCHEN));
        $this->assertFalse($user->hasRole(RoleEnum::ADMIN));
    }

    public function test_invalid_role_or_status_is_rejected(): void
    {
        $token = $this->login(User::factory()->role(RoleEnum::ADMIN)->create());
        $user = User::factory()->create();

        $this->api('PUT', "/api/users/{$user->id}/role", ['role' => 'boss'], $token)
            ->assertStatus(422)->assertJsonValidationErrors('role');
        $this->api('PATCH', "/api/users/{$user->id}/status", ['status' => 'deleted'], $token)
            ->assertStatus(422)->assertJsonValidationErrors('status');
    }

    public function test_roles_come_from_enum(): void
    {
        $token = $this->login(User::factory()->role(RoleEnum::ADMIN)->create());

        $this->api('GET', '/api/roles', [], $token)
            ->assertOk()
            ->assertJsonFragment(['code' => 'kitchen', 'name' => 'Bếp']);
    }

    public function test_internal_user_list_is_cached_and_refreshed_after_write(): void
    {
        User::factory()->role(RoleEnum::SHIPPER)->count(2)->create();

        $first = $this->countQueries(fn () => $this->api('GET', '/internal/users?role=shipper')->assertJsonCount(2, 'data'));
        $second = $this->countQueries(fn () => $this->api('GET', '/internal/users?role=shipper')->assertJsonCount(2, 'data'));
        $this->assertGreaterThan(0, $first); // lần 1: SELECT rồi lưu cache
        $this->assertSame(0, $second);       // lần 2: lấy từ cache

        // Admin khóa 1 shipper → cache bị xóa → danh sách còn 1
        $token = $this->login(User::factory()->role(RoleEnum::ADMIN)->create());
        $shipper = User::where('role', RoleEnum::SHIPPER)->first();
        $this->api('PATCH', "/api/users/{$shipper->id}/status", ['status' => 'locked'], $token)->assertOk();

        $this->api('GET', '/internal/users?role=shipper')->assertJsonCount(1, 'data');
    }

    public function test_response_format(): void
    {
        $user = User::factory()->create();

        $this->api('GET', '/api/auth/me', [], $this->login($user))
            ->assertOk()
            ->assertJsonStructure(['code', 'success', 'data' => ['id', 'role', 'role_name', 'status'], 'msg', 'time'])
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.role_name', 'Khách hàng');
    }
}
