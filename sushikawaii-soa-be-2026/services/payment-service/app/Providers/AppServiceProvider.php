<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use App\Repositories\Interfaces\IPaymentRepository;
use App\Repositories\Eloquent\PaymentRepository;
use App\Repositories\Interfaces\IRefundRequestRepository;
use App\Repositories\Eloquent\RefundRequestRepository;


class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(
            IPaymentRepository::class,
            PaymentRepository::class
        );
        $this->app->bind(
            IRefundRequestRepository::class,
            RefundRequestRepository::class
        );
    }

    public function boot(): void
    {
        //
    }
}
