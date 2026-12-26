<?php

namespace App\Providers;

use App\Repositories\Cache\AddressCacheRepository;
use App\Repositories\Contracts\AddressRepositoryInterface;
use App\Repositories\Contracts\DeliveryLogRepositoryInterface;
use App\Repositories\Contracts\DeliveryRepositoryInterface;
use App\Repositories\Eloquent\DeliveryLogRepository;
use App\Repositories\Eloquent\DeliveryRepository;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    // Ai xin interface → Laravel đưa lớp tương ứng
    public array $bindings = [
        AddressRepositoryInterface::class => AddressCacheRepository::class,
        DeliveryRepositoryInterface::class => DeliveryRepository::class,
        DeliveryLogRepositoryInterface::class => DeliveryLogRepository::class,
    ];

    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
