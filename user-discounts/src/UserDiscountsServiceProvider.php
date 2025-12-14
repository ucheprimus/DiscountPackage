<?php

namespace Owner\UserDiscounts;

use Illuminate\Support\ServiceProvider;
use Owner\UserDiscounts\Services\DiscountService;

class UserDiscountsServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        // Register the main service
        $this->app->singleton(DiscountService::class, function ($app) {
            return new DiscountService();
        });

        // Register facade binding
        $this->app->bind('user-discount', function ($app) {
            return $app->make(DiscountService::class);
        });

        // Merge config
        $this->mergeConfigFrom(
            __DIR__ . '/../config/user-discounts.php',
            'user-discounts'
        );
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        // Publish migrations
        $this->publishes([
            __DIR__ . '/../database/migrations' => database_path('migrations'),
        ], 'user-discounts-migrations');

        // Publish config
        $this->publishes([
            __DIR__ . '/../config/user-discounts.php' => config_path('user-discounts.php'),
        ], 'user-discounts-config');

        // Load migrations from package
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
    }
}