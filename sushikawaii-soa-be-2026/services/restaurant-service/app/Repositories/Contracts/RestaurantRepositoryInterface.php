<?php

namespace App\Repositories\Contracts;

use App\Models\Restaurant;

// HỢP ĐỒNG cho kho nhà hàng (1 chi nhánh: chỉ xem và sửa)
interface RestaurantRepositoryInterface
{
    // ĐỌC
    public function current(): Restaurant;

    // GHI
    public function update(Restaurant $restaurant, array $data): Restaurant;
}
