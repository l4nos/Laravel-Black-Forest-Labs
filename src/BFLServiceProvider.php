<?php

declare(strict_types=1);

namespace Lanos\LaravelBFL;

use Illuminate\Support\ServiceProvider;
use Lanos\LaravelBFL\Services\BFLService;
use Lanos\LaravelBFL\Services\FinetuneService;
use Lanos\PHPBFL\FluxClient;

class BFLServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any package services.
     */
    public function boot(): void
    {
        $this->registerPublishing();
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
    }

    /**
     * Register any package services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/bfl.php', 'bfl');

        $this->app->singleton(FluxClient::class, function ($app) {
            $config = $app['config']->get('bfl');

            return new FluxClient(
                apiKey: $config['api_key'],
                options: $config['http_client_options'] ?? []
            );
        });

        $this->app->singleton(BFLService::class, function ($app) {
            return new BFLService(
                client: $app->make(FluxClient::class),
                config: $app['config']->get('bfl')
            );
        });

        $this->app->alias(BFLService::class, 'bfl');

        $this->app->singleton(FinetuneService::class, function ($app) {
            return new FinetuneService(
                client: $app->make(FluxClient::class),
                config: $app['config']->get('bfl')
            );
        });

        $this->app->alias(FinetuneService::class, 'bfl.finetune');
    }

    /**
     * Register package publishing configuration.
     */
    private function registerPublishing(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/bfl.php' => config_path('bfl.php'),
            ], 'bfl-config');

            $this->publishes([
                __DIR__ . '/../database/migrations' => database_path('migrations'),
            ], 'bfl-migrations');

            $this->publishes([
                __DIR__ . '/../config/bfl.php' => config_path('bfl.php'),
                __DIR__ . '/../database/migrations' => database_path('migrations'),
            ], 'bfl');
        }
    }
}
