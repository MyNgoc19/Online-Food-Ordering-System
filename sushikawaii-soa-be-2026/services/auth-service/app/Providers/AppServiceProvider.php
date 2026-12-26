<?php

namespace App\Providers;

use App\Repositories\Cache\UserCacheRepository;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Ai xin UserRepositoryInterface → Laravel đưa bản CÓ CACHE (bản cache tự gọi bản DB bên trong).
     * Muốn bỏ Redis: đổi vế phải thành Eloquent\UserRepository::class là xong.
     */
    public array $bindings = [
        UserRepositoryInterface::class => UserCacheRepository::class,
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
