<?php

declare(strict_types=1);

namespace Sve1lov\Stock;

use Illuminate\Support\ServiceProvider;

final class StockServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Reservations::class, fn ($app) => new Reservations($app['db']->connection()));
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        if ($this->app->runningInConsole()) {
            $this->commands([ExpireReservations::class]);
        }
    }
}
