<?php

namespace App\Providers;

use App\Repositories\Cache\CategoryCacheRepository;
use App\Repositories\Cache\DishCacheRepository;
use App\Repositories\Cache\RestaurantCacheRepository;
use App\Repositories\Eloquent\ImageRepository;
use App\Repositories\Contracts\CategoryRepositoryInterface;
use App\Repositories\Contracts\DishRepositoryInterface;
use App\Repositories\Contracts\ImageRepositoryInterface;
use App\Repositories\Contracts\RestaurantRepositoryInterface;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Ai xin interface → Laravel đưa bản CÓ CACHE (bản cache tự gọi bản DB bên trong).
     * Muốn bỏ Redis: đổi vế phải thành Eloquent\DishRepository... là xong, không sửa chỗ nào khác.
     */
    public array $bindings = [
        DishRepositoryInterface::class => DishCacheRepository::class,
        CategoryRepositoryInterface::class => CategoryCacheRepository::class,
        RestaurantRepositoryInterface::class => RestaurantCacheRepository::class,
        // Ảnh: không cache Redis (chuỗi base64 nặng) – trình duyệt tự giữ 1 ngày nhờ Cache-Control
        ImageRepositoryInterface::class => ImageRepository::class,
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
        // {dish}, {category} trên route chỉ nhận số → /dishes/abc trả 404 thay vì lỗi SQL của Postgres
        Route::pattern('dish', '[0-9]+');
        Route::pattern('category', '[0-9]+');
    }
}
