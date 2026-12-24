<?php

declare(strict_types=1);

namespace Braunson\FatSecret\Tests;

use Braunson\FatSecret\ServiceProvider;
use Orchestra\Testbench\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected const BASE_URL = 'https://platform.fatsecret.com/rest/server.api';

    protected const TOKEN_URL = 'https://oauth.fatsecret.com/connect/token';

    protected function getPackageProviders($app): array
    {
        return [ServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('cache.default', 'array');
        $app['config']->set('fatsecret.key', 'consumer-key');
        $app['config']->set('fatsecret.secret', 'consumer-secret');
        $app['config']->set('fatsecret.oauth2.client_id', 'client-id');
        $app['config']->set('fatsecret.oauth2.client_secret', 'client-secret');
    }
}
