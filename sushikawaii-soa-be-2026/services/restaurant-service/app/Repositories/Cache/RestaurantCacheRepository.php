<?php

namespace App\Repositories\Cache;

use App\Models\Restaurant;
use App\Repositories\Contracts\RestaurantRepositoryInterface;
use App\Repositories\Eloquent\RestaurantRepository;

// Bọc ngoài RestaurantRepository: thông tin nhà hàng lấy từ Redis, sửa xong thì xóa cache
class RestaurantCacheRepository extends CacheRepository implements RestaurantRepositoryInterface
{
    public function __construct(private RestaurantRepository $db) {}

    public function current(): Restaurant
    {
        return $this->remember('restaurant.current', [], fn () => $this->db->current());
    }

    public function update(Restaurant $restaurant, array $data): Restaurant
    {
        return $this->write(fn () => $this->db->update($restaurant, $data));
    }
}
