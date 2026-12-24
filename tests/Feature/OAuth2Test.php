<?php

declare(strict_types=1);

namespace Braunson\FatSecret\Tests\Feature;

use Braunson\FatSecret\Auth\OAuth2TokenProvider;
use Braunson\FatSecret\Exceptions\ApiException;
use Braunson\FatSecret\Exceptions\AuthenticationException;
use Braunson\FatSecret\Exceptions\ConfigurationException;
use Braunson\FatSecret\Exceptions\TransportException;
use Braunson\FatSecret\Facades\FatSecret;
use Braunson\FatSecret\Tests\TestCase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

class OAuth2Test extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('fatsecret.auth', 'oauth2');
    }

    /**
     * @return array<string, mixed>
     */
    private function tokenResponse(string $token = 'access-1', int $expiresIn = 86400): array
    {
        return ['access_token' => $token, 'token_type' => 'Bearer', 'expires_in' => $expiresIn];
    }

    public function test_it_gets_a_token_and_sends_it_as_a_bearer_token(): void
    {
        Http::fake([
            self::TOKEN_URL => Http::response($this->tokenResponse()),
            self::BASE_URL => Http::response(['foods' => ['total_results' => '1']]),
        ]);

        $result = FatSecret::searchIngredients('apple', 0, 5);

        $this->assertSame('1', $result->foods->total_results);

        Http::assertSentInOrder([
            function (Request $request): bool {
                $this->assertSame(self::TOKEN_URL, $request->url());
                $this->assertSame('POST', $request->method());
                $this->assertSame(['grant_type' => 'client_credentials', 'scope' => 'basic'], $request->data());
                $this->assertSame('Basic '.base64_encode('client-id:client-secret'), $request->header('Authorization')[0]);

                return true;
            },
            function (Request $request): bool {
                $this->assertSame(self::BASE_URL, $request->url());
                $this->assertSame('Bearer access-1', $request->header('Authorization')[0]);
                $this->assertSame([
                    'method' => 'foods.search',
                    'format' => 'json',
                    'page_number' => '0',
                    'max_results' => '5',
                    'search_expression' => 'apple',
                ], $request->data());

                return true;
            },
        ]);
    }

    public function test_the_token_is_cached_until_shortly_before_it_expires(): void
    {
        Http::fake([
            self::TOKEN_URL => Http::sequence()
                ->push($this->tokenResponse('access-1', 3600))
                ->push($this->tokenResponse('access-2', 3600)),
            self::BASE_URL => Http::response(['ok' => true]),
        ]);

        FatSecret::call('foods.search');
        FatSecret::call('foods.search');
        Http::assertSentCount(3);

        $this->travel(3539)->seconds();
        FatSecret::call('foods.search');
        Http::assertSentCount(4);

        $this->travel(2)->seconds();
        FatSecret::call('foods.search');
        Http::assertSentCount(6);

        $this->assertSame('Bearer access-2', Http::recorded()->last()[0]->header('Authorization')[0]);
    }

    public function test_a_token_with_a_short_life_is_not_cached(): void
    {
        Http::fake([
            self::TOKEN_URL => Http::response($this->tokenResponse('access-1', 30)),
            self::BASE_URL => Http::response(['ok' => true]),
        ]);

        FatSecret::call('foods.search');
        FatSecret::call('foods.search');

        Http::assertSentCount(4);
    }

    public function test_an_invalid_token_error_gets_a_new_token_and_tries_one_more_time(): void
    {
        Http::fake([
            self::TOKEN_URL => Http::sequence()
                ->push($this->tokenResponse('stale'))
                ->push($this->tokenResponse('fresh')),
            self::BASE_URL => Http::sequence()
                ->push(['error' => ['code' => 13, 'message' => 'Invalid token']])
                ->push(['ok' => true]),
        ]);

        $result = FatSecret::call('foods.search');

        $this->assertTrue($result->ok);
        Http::assertSentCount(4);
        $this->assertSame('Bearer fresh', Http::recorded()->last()[0]->header('Authorization')[0]);
    }

    public function test_a_second_invalid_token_error_is_thrown(): void
    {
        Http::fake([
            self::TOKEN_URL => Http::response($this->tokenResponse()),
            self::BASE_URL => Http::response(['error' => ['code' => 13, 'message' => 'Invalid token']]),
        ]);

        try {
            FatSecret::call('foods.search');
            $this->fail('No exception was thrown.');
        } catch (ApiException $e) {
            $this->assertSame(13, $e->getCode());
            Http::assertSentCount(4);
        }
    }

    public function test_other_api_errors_do_not_try_again(): void
    {
        Http::fake([
            self::TOKEN_URL => Http::response($this->tokenResponse()),
            self::BASE_URL => Http::response(['error' => ['code' => 14, 'message' => 'Missing scope']]),
        ]);

        try {
            FatSecret::call('foods.search');
            $this->fail('No exception was thrown.');
        } catch (ApiException $e) {
            $this->assertSame(14, $e->getCode());
            Http::assertSentCount(2);
        }
    }

    public function test_a_refused_token_request_throws_an_authentication_exception(): void
    {
        Http::fake([self::TOKEN_URL => Http::response(['error' => 'invalid_client'], 400)]);

        try {
            FatSecret::call('foods.search');
            $this->fail('No exception was thrown.');
        } catch (AuthenticationException $e) {
            $this->assertSame(400, $e->status);
            $this->assertSame(0, $e->getCode());
            $this->assertStringContainsString('invalid_client', $e->getMessage());
            $this->assertStringNotContainsString('client-secret', $e->getMessage().$e->getTraceAsString());
            Http::assertSentCount(1);
        }
    }

    public function test_a_token_response_without_a_token_throws_an_authentication_exception(): void
    {
        Http::fake([self::TOKEN_URL => Http::response('<html></html>')]);

        $this->expectException(AuthenticationException::class);

        FatSecret::call('foods.search');
    }

    public function test_a_connection_failure_of_the_token_endpoint_throws_a_transport_exception(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 6'));

        try {
            FatSecret::call('foods.search');
            $this->fail('No exception was thrown.');
        } catch (TransportException $e) {
            $this->assertNull($e->getPrevious());
            $this->assertNull($e->status);
            $this->assertStringContainsString('cURL error 6', $e->getMessage());
        }
    }

    public function test_a_transfer_error_with_a_response_of_the_token_endpoint_throws_a_transport_exception(): void
    {
        Http::fake(fn () => throw Http::failedRequest('partial', 500));

        try {
            FatSecret::call('foods.search');
            $this->fail('No exception was thrown.');
        } catch (TransportException $e) {
            $this->assertSame(500, $e->status);
            $this->assertNull($e->getPrevious());
        }
    }

    public function test_missing_client_credentials_throw_a_configuration_exception(): void
    {
        config(['fatsecret.oauth2.client_secret' => null]);
        Http::fake();

        try {
            FatSecret::call('foods.search');
            $this->fail('No exception was thrown.');
        } catch (ConfigurationException) {
            Http::assertNothingSent();
        }
    }

    public function test_a_token_url_without_https_is_refused(): void
    {
        config(['fatsecret.oauth2.token_url' => 'http://oauth.fatsecret.com/connect/token']);
        Http::fake();

        try {
            FatSecret::call('foods.search');
            $this->fail('No exception was thrown.');
        } catch (ConfigurationException) {
            Http::assertNothingSent();
        }
    }

    public function test_the_scope_is_configurable_and_has_its_own_cache_entry(): void
    {
        Http::fake([
            self::TOKEN_URL => Http::response($this->tokenResponse()),
            self::BASE_URL => Http::response(['ok' => true]),
        ]);

        $scopes = fn (): array => Http::recorded(fn (Request $request): bool => $request->url() === self::TOKEN_URL)
            ->map(fn (array $pair): string => $pair[0]->data()['scope'])
            ->values()
            ->all();

        FatSecret::call('foods.search');
        $this->assertSame(['basic'], $scopes());

        // A client with a different scope does not use the cached token of the first scope.
        config(['fatsecret.oauth2.scope' => 'basic premier']);
        $this->app->forgetInstance(\Braunson\FatSecret\FatSecret::class);
        FatSecret::clearResolvedInstances();

        FatSecret::call('foods.search');
        FatSecret::call('foods.search');
        $this->assertSame(['basic', 'basic premier'], $scopes());
    }

    #[DataProvider('profileMethods')]
    public function test_the_profile_methods_are_signed_with_oauth1_in_oauth2_mode(\Closure $call, string $method): void
    {
        Http::fake([self::BASE_URL => Http::response(['profile' => []])]);

        $call();

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) use ($method): bool {
            $this->assertSame(self::BASE_URL, $request->url());
            $this->assertSame($method, $request->data()['method']);
            $this->assertFalse($request->hasHeader('Authorization'));
            $this->assertSame('consumer-key', $request->data()['oauth_consumer_key']);
            $this->assertNotEmpty($request->data()['oauth_signature']);

            return true;
        });
    }

    /**
     * @return array<string, array{0: \Closure, 1: string}>
     */
    public static function profileMethods(): array
    {
        return [
            'profileCreate' => [fn () => FatSecret::profileCreate('u'), 'profile.create'],
            'profileGetAuth' => [fn () => FatSecret::profileGetAuth('u'), 'profile.get_auth'],
            'profileRequestScriptSessionKey' => [
                fn () => FatSecret::profileRequestScriptSessionKey(['user_id' => 'u']),
                'profile.request_script_session_key',
            ],
            'call' => [fn () => FatSecret::call('Profile.Create'), 'Profile.Create'],
        ];
    }

    public function test_a_missing_token_url_uses_the_fatsecret_url(): void
    {
        config(['fatsecret.oauth2' => ['client_id' => 'client-id', 'client_secret' => 'client-secret']]);
        Http::fake([
            self::TOKEN_URL => Http::response($this->tokenResponse()),
            self::BASE_URL => Http::response(['ok' => true]),
        ]);

        $this->assertTrue(FatSecret::call('foods.search')->ok);
    }

    public function test_the_token_request_uses_the_timeouts_and_does_not_permit_redirects(): void
    {
        config(['fatsecret.timeout' => 7, 'fatsecret.connect_timeout' => 3]);
        $options = [];

        Http::fake(function (Request $request, array $sent) use (&$options) {
            $options[$request->url()] = $sent;

            return Http::response($request->url() === self::TOKEN_URL ? $this->tokenResponse() : ['ok' => true]);
        });

        FatSecret::call('foods.search');

        $this->assertSame(7, $options[self::TOKEN_URL]['timeout']);
        $this->assertSame(3, $options[self::TOKEN_URL]['connect_timeout']);
        $this->assertFalse($options[self::TOKEN_URL]['allow_redirects']);
    }

    public function test_the_cached_value_is_the_token_only_and_can_be_removed(): void
    {
        Http::fake([
            self::TOKEN_URL => Http::response($this->tokenResponse()),
            self::BASE_URL => Http::response(['ok' => true]),
        ]);

        $provider = new OAuth2TokenProvider(Http::getFacadeRoot(), Cache::store(), config('fatsecret.oauth2'));

        $this->assertSame('access-1', $provider->token());
        $this->assertSame('access-1', $provider->token());
        Http::assertSentCount(1);

        $provider->forget();
        $provider->token();
        Http::assertSentCount(2);
    }
}
