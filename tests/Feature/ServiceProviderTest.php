<?php

declare(strict_types=1);

namespace Braunson\FatSecret\Tests\Feature;

use Braunson\FatSecret\Facade;
use Braunson\FatSecret\Facades\Facade as LegacyFacade;
use Braunson\FatSecret\Facades\FatSecret as FatSecretFacade;
use Braunson\FatSecret\FatSecret;
use Braunson\FatSecret\FatSecretServiceProvider;
use Braunson\FatSecret\ServiceProvider;
use Braunson\FatSecret\Tests\TestCase;
use Illuminate\Support\Facades\Http;

class ServiceProviderTest extends TestCase
{
    public function test_the_client_is_a_singleton_with_the_version_5_container_name(): void
    {
        $this->assertInstanceOf(FatSecret::class, $this->app->make('fatsecret'));
        $this->assertSame($this->app->make(FatSecret::class), $this->app->make('fatsecret'));
    }

    public function test_the_facades_resolve_the_client(): void
    {
        $this->assertSame($this->app->make(FatSecret::class), FatSecretFacade::getFacadeRoot());
        $this->assertSame($this->app->make(FatSecret::class), LegacyFacade::getFacadeRoot());
        $this->assertSame($this->app->make(FatSecret::class), Facade::getFacadeRoot());
    }

    public function test_the_version_5_facade_class_calls_the_api(): void
    {
        Http::fake([self::BASE_URL => Http::response(['food' => ['food_id' => '1']])]);

        $this->assertSame('1', LegacyFacade::getIngredient('1')->food->food_id);
    }

    public function test_a_replacement_of_the_container_name_is_used_by_the_facades(): void
    {
        $mock = \Mockery::mock(FatSecret::class);
        $mock->shouldReceive('getIngredient')->with(5)->andReturn((object) ['mock' => true]);

        $this->app->instance('fatsecret', $mock);

        $this->assertTrue(FatSecretFacade::getIngredient(5)->mock);
        $this->assertTrue(LegacyFacade::getIngredient(5)->mock);
    }

    public function test_the_version_5_0_service_provider_class_exists(): void
    {
        $this->assertInstanceOf(ServiceProvider::class, new FatSecretServiceProvider($this->app));
    }

    public function test_the_version_5_0_credentials_in_the_services_configuration_are_used(): void
    {
        config([
            'fatsecret.key' => null,
            'fatsecret.secret' => null,
            'services.fatsecret' => ['key' => 'services-key', 'secret' => 'services-secret'],
        ]);
        Http::fake([self::BASE_URL => Http::response(['ok' => true])]);

        FatSecretFacade::call('foods.search');

        Http::assertSent(fn ($request): bool => $request->data()['oauth_consumer_key'] === 'services-key');
    }

    public function test_the_default_configuration_is_merged(): void
    {
        $this->assertSame('oauth1', config('fatsecret.auth'));
        $this->assertSame(self::BASE_URL, config('fatsecret.base_url'));
        $this->assertSame(self::TOKEN_URL, config('fatsecret.oauth2.token_url'));
        $this->assertSame('basic', config('fatsecret.oauth2.scope'));
        $this->assertSame(10, config('fatsecret.timeout'));
    }

    public function test_the_configuration_file_can_be_published(): void
    {
        $paths = ServiceProvider::pathsToPublish(ServiceProvider::class, 'fatsecret-config');

        $this->assertCount(1, $paths);
        $this->assertFileExists(array_key_first($paths));
        $this->assertSame(config_path('fatsecret.php'), array_values($paths)[0]);
        $this->assertSame($paths, ServiceProvider::pathsToPublish(ServiceProvider::class, 'config'));
    }

    public function test_the_package_is_set_up_for_auto_discovery(): void
    {
        $composer = json_decode((string) file_get_contents(__DIR__.'/../../composer.json'), true);

        $this->assertSame([ServiceProvider::class], $composer['extra']['laravel']['providers']);
        $this->assertSame(FatSecretFacade::class, $composer['extra']['laravel']['aliases']['FatSecret']);
    }
}
