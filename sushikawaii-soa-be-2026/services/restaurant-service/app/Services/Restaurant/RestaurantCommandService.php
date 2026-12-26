<?php

namespace App\Services\Restaurant;

use App\Models\Restaurant;
use App\Repositories\Contracts\RestaurantRepositoryInterface;

// SERVICE nhà hàng – PHÍA GHI (CQRS Command): sửa thông tin, giờ mở cửa, đóng / mở cửa
class RestaurantCommandService
{
    public function __construct(private RestaurantRepositoryInterface $restaurants) {}

    public function update(array $data): Restaurant
    {
        return $this->restaurants->update($this->restaurants->current(), $data);
    }
}
