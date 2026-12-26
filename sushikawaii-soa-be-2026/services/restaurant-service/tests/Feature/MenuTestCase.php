<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Lớp cha cho test restaurant-service.
 * Không có JWT ở đây: giả lập gateway bằng cách gửi header X-User-Id, X-User-Role.
 */
abstract class MenuTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class); // 1 nhà hàng, 5 danh mục, 18 món
    }

    /** Gọi API với vai trò $role (null = khách chưa đăng nhập) */
    protected function as(?string $role, string $method, string $uri, array $data = []): TestResponse
    {
        $headers = $role ? ['X-User-Id' => 'user-'.$role, 'X-User-Role' => $role] : [];

        return $this->json($method, $uri, $data, $headers);
    }
}
