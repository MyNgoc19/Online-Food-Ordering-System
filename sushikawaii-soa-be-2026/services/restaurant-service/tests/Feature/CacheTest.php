<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;

/**
 * Kiểm tra CacheRepository: lần đọc thứ 2 KHÔNG chạm DB, ghi xong thì đọc lại dữ liệu mới.
 * (Test dùng cache "array" thay Redis – cùng cách hoạt động, không cần chạy Redis.)
 */
class CacheTest extends MenuTestCase
{
    private function countQueries(callable $fn): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $fn();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    public function test_second_read_comes_from_cache(): void
    {
        $first = $this->countQueries(fn () => $this->getJson('/api/menu/dishes?q=sushi')->assertOk());
        $second = $this->countQueries(fn () => $this->getJson('/api/menu/dishes?q=sushi')->assertOk());

        $this->assertGreaterThan(0, $first);  // lần 1: SELECT từ DB rồi lưu cache
        $this->assertSame(0, $second);        // lần 2: lấy từ cache, không SELECT nào
    }

    public function test_each_filter_has_its_own_cache(): void
    {
        $this->getJson('/api/menu/dishes?category=sushi')->assertOk();

        // bộ lọc khác → key cache khác → phải SELECT
        $this->assertGreaterThan(0, $this->countQueries(fn () => $this->getJson('/api/menu/dishes?category=drink')->assertOk()));
    }

    public function test_write_clears_cache(): void
    {
        $this->getJson('/api/menu/dishes/1');
        $this->getJson('/api/menu/dishes?q=sushi')->assertOk(); // đã vào cache

        $this->as('manager', 'PATCH', '/api/menu/dishes/1/price', ['price' => 123000])->assertOk();

        // đổi giá → cache bị xóa → đọc lại thấy giá mới
        $this->assertGreaterThan(0, $this->countQueries(fn () => $this->getJson('/api/menu/dishes?q=sushi')->assertOk()));
        $this->getJson('/api/menu/dishes?include_hidden=1')->assertJsonFragment(['id' => 1, 'price' => 123000]);
    }

    public function test_reserve_stock_clears_cache(): void
    {
        $before = collect($this->getJson('/api/menu/dishes')->json('data'))->firstWhere('id', 5)['stock'];

        $this->postJson('/internal/dishes/reserve', ['items' => [['id' => 5, 'qty' => 2]]])->assertOk();

        $after = collect($this->getJson('/api/menu/dishes')->json('data'))->firstWhere('id', 5)['stock'];
        $this->assertSame($before - 2, $after); // thực đơn thấy ngay số suất mới
    }

    public function test_restaurant_closed_is_seen_immediately(): void
    {
        $this->getJson('/api/menu/restaurant')->assertJsonPath('data.status', 'open'); // vào cache

        $this->as('admin', 'PUT', '/api/menu/restaurant', ['status' => 'closed'])->assertOk();

        $this->getJson('/api/menu/restaurant')->assertJsonPath('data.status', 'closed');
        $this->postJson('/internal/dishes/reserve', ['items' => [['id' => 5, 'qty' => 1]]])->assertStatus(409);
    }
}
