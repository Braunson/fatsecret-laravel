<?php

declare(strict_types=1);

namespace Braunson\FatSecret;

use Braunson\FatSecret\Auth\OAuth1Signer;
use Braunson\FatSecret\Auth\OAuth2TokenProvider;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider as IlluminateServiceProvider;

class ServiceProvider extends IlluminateServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom($this->configPath(), 'fatsecret');

        $this->app->singleton(FatSecret::class, function (Application $app): FatSecret {
            /** @var array<string, mixed> $config */
            $config = $app->make('config')->get('fatsecret', []);
            $http = $app->make(HttpFactory::class);

            /** @var array<string, mixed> $oauth2 */
            $oauth2 = (array) ($config['oauth2'] ?? []);

            return new FatSecret(
                $http,
                new OAuth1Signer(
                    // Version 5.0 had the credentials in config/services.php.
                    $config['key'] ?? $app->make('config')->get('services.fatsecret.key'),
                    $config['secret'] ?? $app->make('config')->get('services.fatsecret.secret'),
                ),
                new OAuth2TokenProvider(
                    $http,
                    $app->make(CacheFactory::class)->store($oauth2['cache_store'] ?? null),
                    $oauth2 + [
                        'timeout' => $config['timeout'] ?? 10,
                        'connect_timeout' => $config['connect_timeout'] ?? 5,
                    ],
                ),
                $config,
            );
        });

        $this->app->alias(FatSecret::class, 'fatsecret');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([$this->configPath() => config_path('fatsecret.php')], ['config', 'fatsecret-config']);
        }
    }

    protected function configPath(): string
    {
        return __DIR__.'/../config/fatsecret.php';
    }
}
