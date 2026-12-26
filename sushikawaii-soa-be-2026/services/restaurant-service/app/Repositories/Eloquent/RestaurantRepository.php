<?php

namespace App\Repositories\Eloquent;

use App\Models\Restaurant;
use App\Repositories\Contracts\RestaurantRepositoryInterface;

// REPOSITORY (DB) – chỉ làm việc với bảng restaurants (hệ thống có 1 chi nhánh)
class RestaurantRepository implements RestaurantRepositoryInterface
{
    // Nhà hàng duy nhất (dòng đầu tiên)
    public function current(): Restaurant
    {
        return Restaurant::query()->oldest('id')->firstOrFail();
    }

    public function update(Restaurant $restaurant, array $data): Restaurant
    {
        $restaurant->update($data);

        return $restaurant;
    }
}
