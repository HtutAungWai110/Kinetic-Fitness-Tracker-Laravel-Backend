<?php

namespace App\Providers;

use App\Services\Calories\ActivityCatalog;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(ActivityCatalog::class, static fn (): ActivityCatalog => new ActivityCatalog);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
