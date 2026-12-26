<?php

namespace App\Services\Restaurant;

use App\Models\Restaurant;
use App\Repositories\Contracts\RestaurantRepositoryInterface;

/**
 * SERVICE nhà hàng – PHÍA ĐỌC (CQRS Query), đọc qua RestaurantRepositoryInterface (có cache Redis).
 * Phía GHI: RestaurantCommandService.
 */
class RestaurantQueryService
{
    public function __construct(private RestaurantRepositoryInterface $restaurants) {}

    public function current(): Restaurant
    {
        return $this->restaurants->current();
    }
}
