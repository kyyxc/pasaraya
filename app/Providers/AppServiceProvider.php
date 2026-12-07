<?php

namespace App\Providers;

use App\Services\DemoPayoutTransferProvider;
use App\Services\PayoutTransferProvider;
use App\Services\UnavailablePayoutTransferProvider;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $providerClass = config('services.payout.provider_class');

        if (! $providerClass
            && config('services.payout.demo_enabled', false)
            && $this->app->environment(['local', 'testing'])) {
            $providerClass = DemoPayoutTransferProvider::class;
        }

        $providerClass = $providerClass ?: UnavailablePayoutTransferProvider::class;
        $this->app->bind(PayoutTransferProvider::class, $providerClass);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
