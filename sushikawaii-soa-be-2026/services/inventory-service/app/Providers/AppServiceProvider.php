<?php

namespace App\Providers;

use App\Repositories\Cache\CatalogCacheRepository;
use App\Repositories\Contracts\CatalogRepositoryInterface;
use App\Repositories\Contracts\StockRepositoryInterface;
use App\Repositories\Eloquent\StockRepository;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    // Ai xin interface → Laravel đưa lớp tương ứng
    public array $bindings = [
        CatalogRepositoryInterface::class => CatalogCacheRepository::class, // danh mục: có cache
        StockRepositoryInterface::class => StockRepository::class,          // tồn kho: luôn đọc DB (không cache)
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
