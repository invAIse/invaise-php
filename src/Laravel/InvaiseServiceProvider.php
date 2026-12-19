<?php

declare(strict_types=1);

namespace Invaise\Laravel;

use Illuminate\Support\ServiceProvider;
use Invaise\Invaise;
use Invaise\Laravel\Http\Middleware\VerifyInvaiseWebhook;

/**
 * Laravel integration (invaise #764): config/invaise.php, the Invaise client as a singleton, the Invaise facade
 * and the `invaise.webhook` middleware. Auto-discovered through composer.json extra.laravel.
 */
final class InvaiseServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../../config/invaise.php', 'invaise');

        $this->app->singleton(Invaise::class, static function ($app): Invaise {
            return new Invaise((array) $app['config']->get('invaise', []));
        });
        $this->app->alias(Invaise::class, 'invaise');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../../config/invaise.php' => $this->app->configPath('invaise.php')], 'invaise-config');
        }
        $this->app['router']->aliasMiddleware('invaise.webhook', VerifyInvaiseWebhook::class);
    }
}
