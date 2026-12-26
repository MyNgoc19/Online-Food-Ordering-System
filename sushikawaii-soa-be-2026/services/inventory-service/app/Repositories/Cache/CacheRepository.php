<?php

namespace App\Repositories\Cache;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * LỚP CHA DÙNG CHUNG cho mọi CacheRepository (giống hệt bên restaurant-service, chỉ khác $prefix).
 *
 * ĐỌC  → remember(): có trong Redis thì trả luôn, chưa có thì gọi DB rồi lưu vào Redis (10 phút).
 * GHI  → write(): gọi DB xong thì xóa cache, lần đọc sau lấy dữ liệu mới.
 *
 * Xóa cache bằng "SỐ PHIÊN BẢN": mọi key đều kèm version, vd "ghn:v1:ghn.provinces:<hash>".
 * Ghi dữ liệu → tăng version lên 8 → các key v7 không còn ai đọc (Redis tự hết hạn) → không cần
 * đi tìm từng key để xóa.
 */
abstract class CacheRepository
{
    protected string $prefix = 'stock'; // tiền tố key Redis của inventory-service (restaurant 'menu', auth 'users', delivery 'ghn')

    private const TTL = 600; // giây

    // Đọc có cache. $params: tham số truy vấn (bộ lọc, id...) để mỗi kiểu tìm kiếm 1 key riêng
    protected function remember(string $name, array $params, Closure $query): mixed
    {
        $version = Cache::get("{$this->prefix}:version", 1);
        $key = "{$this->prefix}:v{$version}:{$name}:".md5(serialize($params));

        return Cache::remember($key, self::TTL, $query);
    }

    // Ghi dữ liệu rồi xóa cache
    protected function write(Closure $command): mixed
    {
        $result = $command();
        $this->flush();

        return $result;
    }

    /**
     * Tăng version SAU KHI transaction commit (không có transaction thì chạy ngay).
     * Nếu xóa cache trước khi commit, 1 request đọc chen vào giữa sẽ lưu lại dữ liệu CŨ vào cache.
     */
    protected function flush(): void
    {
        DB::afterCommit(function () {
            Cache::add("{$this->prefix}:version", 1); // chưa có key thì tạo = 1
            Cache::increment("{$this->prefix}:version");
        });
    }
}
