<?php

namespace Alashqar\Idempotency;

use Alashqar\Idempotency\Console\PruneIdempotencyKeys;
use Alashqar\Idempotency\Contracts\Store;
use Alashqar\Idempotency\Middleware\EnsureIdempotency;
use Alashqar\Idempotency\Stores\CacheStore;
use Alashqar\Idempotency\Stores\DatabaseStore;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;

class IdempotencyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/idempotency.php', 'idempotency');

        $this->app->singleton(Store::class, function ($app): Store {
            $config = $app['config']->get('idempotency');

            if (($config['store'] ?? 'database') === 'cache') {
                return new CacheStore(
                    $app['cache']->store($config['cache_store'] ?? null),
                    'idempotency:',
                    (int) ($config['ttl'] ?? 86400),
                );
            }

            return new DatabaseStore(
                $config['table'] ?? 'idempotency_keys',
                (int) ($config['ttl'] ?? 86400),
            );
        });
    }

    public function boot(Router $router): void
    {
        $router->aliasMiddleware('idempotency', EnsureIdempotency::class);

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        if ($this->app->runningInConsole()) {
            $this->commands([PruneIdempotencyKeys::class]);

            $this->publishes([
                __DIR__.'/../config/idempotency.php' => $this->app->configPath('idempotency.php'),
            ], 'idempotency-config');

            $this->publishes([
                __DIR__.'/../database/migrations' => $this->app->databasePath('migrations'),
            ], 'idempotency-migrations');
        }
    }
}
