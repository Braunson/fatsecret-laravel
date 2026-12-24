<?php

declare(strict_types=1);

namespace Braunson\FatSecret\Tests\Feature;

use Braunson\FatSecret\Auth\OAuth1Signer;
use Braunson\FatSecret\Exceptions\ApiException;
use Braunson\FatSecret\Exceptions\ConfigurationException;
use Braunson\FatSecret\Exceptions\TransportException;
use Braunson\FatSecret\Facades\FatSecret;
use Braunson\FatSecret\FatSecretException;
use Braunson\FatSecret\Tests\TestCase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

class FatSecretTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    /**
     * Assert that one signed request was sent with these method parameters.
     *
     * @param  array<string, string>  $expected
     */
    private function assertSignedRequest(array $expected, ?string $token = null, ?string $tokenSecret = null): void
    {
        Http::assertSentCount(1);

        Http::assertSent(function (Request $request) use ($expected, $token, $tokenSecret): bool {
            $data = $request->data();
            $oauth = array_filter($data, fn (string $key): bool => str_starts_with($key, 'oauth_'), ARRAY_FILTER_USE_KEY);
            $signature = $data['oauth_signature'];
            unset($data['oauth_signature']);

            $this->assertSame('POST', $request->method());
            $this->assertSame(self::BASE_URL, $request->url());
            $this->assertTrue($request->isForm());
            $this->assertFalse($request->hasHeader('Authorization'));
            $this->assertEquals($expected + ['format' => 'json'], array_diff_key($data, $oauth));
            $this->assertSame('consumer-key', $data['oauth_consumer_key']);
            $this->assertSame($token, $data['oauth_token'] ?? null);

            // Calculate the signature again, independently of the request that was sent.
            $again = (new OAuth1Signer('consumer-key', 'consumer-secret'))->sign(
                'POST', self::BASE_URL, array_diff_key($data, $oauth), $token, $tokenSecret,
                $data['oauth_nonce'], (int) $data['oauth_timestamp'],
            );
            $this->assertSame($again['oauth_signature'], $signature);

            return true;
        });
    }

    public function test_search_ingredients(): void
    {
        Http::fake([self::BASE_URL => Http::response(['foods' => ['total_results' => '2']])]);

        $result = FatSecret::searchIngredients('chicken & rice', 2, 10);

        $this->assertSame('2', $result->foods->total_results);
        $this->assertSignedRequest([
            'method' => 'foods.search',
            'page_number' => '2',
            'max_results' => '10',
            'search_expression' => 'chicken & rice',
        ]);
    }

    public function test_search_ingredients_uses_the_version_5_defaults(): void
    {
        Http::fake([self::BASE_URL => Http::response(['foods' => []])]);

        FatSecret::searchIngredients('quiz');

        $this->assertSignedRequest([
            'method' => 'foods.search',
            'page_number' => '0',
            'max_results' => '50',
            'search_expression' => 'quiz',
        ]);
    }

    public function test_get_ingredient(): void
    {
        Http::fake([self::BASE_URL => Http::response(['food' => ['food_id' => '33691']])]);

        $result = FatSecret::getIngredient(33691);

        $this->assertSame('33691', $result->food->food_id);
        $this->assertSignedRequest(['method' => 'food.get', 'food_id' => '33691']);
    }

    public function test_profile_create_with_and_without_a_user_id(): void
    {
        Http::fake([self::BASE_URL => Http::response(['profile' => ['auth_token' => 't', 'auth_secret' => 's']])]);

        $result = FatSecret::profileCreate('user-1');

        $this->assertSame('t', $result->profile->auth_token);
        $this->assertSignedRequest(['method' => 'profile.create', 'user_id' => 'user-1']);
    }

    public function test_profile_create_without_a_user_id_does_not_send_the_parameter(): void
    {
        Http::fake([self::BASE_URL => Http::response(['profile' => []])]);

        FatSecret::profileCreate();

        $this->assertSignedRequest(['method' => 'profile.create']);
    }

    public function test_profile_get_auth(): void
    {
        Http::fake([self::BASE_URL => Http::response(['profile' => ['auth_token' => 't', 'auth_secret' => 's']])]);

        $result = FatSecret::profileGetAuth('user-1');

        $this->assertSame('s', $result->profile->auth_secret);
        $this->assertSignedRequest(['method' => 'profile.get_auth', 'user_id' => 'user-1']);
    }

    public function test_profile_request_script_session_key_with_a_user_id(): void
    {
        Http::fake([self::BASE_URL => Http::response(['session_key' => 'abc'])]);

        $result = FatSecret::profileRequestScriptSessionKey(['user_id' => 'user-1'], 30, 5, '.*example\.com', true);

        $this->assertSame('abc', $result->session_key);
        $this->assertSignedRequest([
            'method' => 'profile.request_script_session_key',
            'user_id' => 'user-1',
            'expires' => '30',
            'consume_within' => '5',
            'permitted_referrer_regex' => '.*example\.com',
            'cookie' => 'true',
        ]);
    }

    public function test_profile_request_script_session_key_with_a_token_and_the_defaults(): void
    {
        Http::fake([self::BASE_URL => Http::response(['session_key' => 'abc'])]);

        FatSecret::profileRequestScriptSessionKey(['token' => 'p-token', 'secret' => 'p-secret'], -1, -1, null, false);

        $this->assertSignedRequest(['method' => 'profile.request_script_session_key'], 'p-token', 'p-secret');
    }

    public function test_call_sends_all_types_of_scalar_parameters(): void
    {
        Http::fake([self::BASE_URL => Http::response(['ok' => true])]);

        FatSecret::call('some.method', ['a' => 1, 'b' => 1.5, 'c' => true, 'd' => false, 'e' => null, 'f' => 'text']);

        $this->assertSignedRequest([
            'method' => 'some.method', 'a' => '1', 'b' => '1.5', 'c' => 'true', 'd' => 'false', 'f' => 'text',
        ]);
    }

    public function test_call_with_a_profile_token(): void
    {
        Http::fake([self::BASE_URL => Http::response(['ok' => true])]);

        FatSecret::call('food_entries.get', ['date' => 19000], 'p-token', 'p-secret');

        $this->assertSignedRequest(['method' => 'food_entries.get', 'date' => '19000'], 'p-token', 'p-secret');
    }

    public function test_with_profile_signs_with_the_profile_and_does_not_change_the_shared_client(): void
    {
        Http::fake([self::BASE_URL => Http::response(['ok' => true])]);

        $client = FatSecret::withProfile('p-token', 'p-secret');

        $this->assertNotSame(FatSecret::getFacadeRoot(), $client);

        $client->call('weight.get');
        $this->assertSignedRequest(['method' => 'weight.get'], 'p-token', 'p-secret');
    }

    public function test_the_shared_client_stays_without_a_profile_after_with_profile(): void
    {
        Http::fake([self::BASE_URL => Http::response(['ok' => true])]);

        FatSecret::withProfile('p-token', 'p-secret');
        FatSecret::call('foods.search');

        $this->assertSignedRequest(['method' => 'foods.search']);
    }

    public function test_the_profile_is_used_in_oauth2_mode_too(): void
    {
        config(['fatsecret.auth' => 'oauth2']);
        Http::fake([self::BASE_URL => Http::response(['ok' => true])]);

        FatSecret::call('weight.get', [], 'p-token', 'p-secret');

        $this->assertSignedRequest(['method' => 'weight.get'], 'p-token', 'p-secret');
    }

    public function test_an_api_error_throws_an_api_exception(): void
    {
        Http::fake([self::BASE_URL => Http::response(['error' => ['code' => '8', 'message' => 'Invalid signature']])]);

        try {
            FatSecret::getIngredient(1);
            $this->fail('No exception was thrown.');
        } catch (FatSecretException $e) {
            $this->assertInstanceOf(ApiException::class, $e);
            $this->assertSame(8, $e->getCode());
            $this->assertSame('Invalid signature', $e->getMessage());
        }
    }

    public function test_an_api_error_with_a_failure_status_is_an_api_exception(): void
    {
        Http::fake([self::BASE_URL => Http::response(['error' => ['code' => 12, 'message' => 'Too many actions']], 429)]);

        $this->expectException(ApiException::class);
        $this->expectExceptionCode(12);

        FatSecret::getIngredient(1);
    }

    public function test_an_error_that_is_not_an_object_is_an_api_exception(): void
    {
        Http::fake([self::BASE_URL => Http::response(['error' => 'invalid_request'], 400)]);

        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('invalid_request');

        FatSecret::getIngredient(1);
    }

    #[DataProvider('badResponses')]
    public function test_a_bad_response_throws_a_transport_exception(string $body, int $status): void
    {
        Http::fake([self::BASE_URL => Http::response($body, $status)]);

        try {
            FatSecret::getIngredient(1);
            $this->fail('No exception was thrown.');
        } catch (TransportException $e) {
            $this->assertSame($status, $e->status);
            $this->assertSame(0, $e->getCode());
            $this->assertStringNotContainsString('consumer-secret', $e->getMessage());
        }
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function badResponses(): array
    {
        return [
            'html' => ['<html>Bad gateway</html>', 502],
            'empty' => ['', 200],
            'json list' => ['[1,2]', 200],
            'json scalar' => ['"text"', 200],
            'server error with json' => ['{"detail":"x"}', 500],
        ];
    }

    public function test_a_transfer_error_with_a_response_throws_a_transport_exception(): void
    {
        Http::fake(fn () => throw Http::failedRequest('partial', 500));

        try {
            FatSecret::getIngredient(1);
            $this->fail('No exception was thrown.');
        } catch (TransportException $e) {
            $this->assertSame(500, $e->status);
            $this->assertNull($e->getPrevious());
        }
    }

    public function test_a_redirect_is_not_followed(): void
    {
        Http::fake([
            self::BASE_URL => Http::response('{}', 302, ['Location' => 'https://example.com/elsewhere']),
            'example.com/*' => Http::response(['ok' => true]),
        ]);

        try {
            FatSecret::getIngredient(1);
            $this->fail('No exception was thrown.');
        } catch (TransportException $e) {
            $this->assertSame(302, $e->status);
            Http::assertSentCount(1);
        }
    }

    public function test_the_request_uses_the_configured_timeouts_and_does_not_permit_redirects(): void
    {
        config(['fatsecret.timeout' => 7, 'fatsecret.connect_timeout' => 3]);
        $options = [];

        Http::fake(function (Request $request, array $sent) use (&$options) {
            $options = $sent;

            return Http::response(['ok' => true]);
        });

        FatSecret::call('foods.search');

        $this->assertSame(7, $options['timeout']);
        $this->assertSame(3, $options['connect_timeout']);
        $this->assertFalse($options['allow_redirects']);
        $this->assertNotFalse($options['verify'] ?? true);
    }

    public function test_a_missing_base_url_uses_the_fatsecret_url(): void
    {
        config(['fatsecret.base_url' => null]);
        Http::fake([self::BASE_URL => Http::response(['ok' => true])]);

        FatSecret::call('foods.search');

        $this->assertSignedRequest(['method' => 'foods.search']);
    }

    public function test_parameter_names_with_a_dot_are_sent(): void
    {
        Http::fake([self::BASE_URL => Http::response(['ok' => true])]);

        FatSecret::call('recipes.search.v3', ['calories.from' => 100, 'calories.to' => 200]);

        $this->assertSignedRequest(['method' => 'recipes.search.v3', 'calories.from' => '100', 'calories.to' => '200']);
    }

    public function test_a_connection_failure_throws_a_transport_exception(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28'));

        try {
            FatSecret::getIngredient(1);
            $this->fail('No exception was thrown.');
        } catch (TransportException $e) {
            $this->assertNull($e->getPrevious());
            $this->assertNull($e->status);
            $this->assertStringContainsString('cURL error 28', $e->getMessage());
        }
    }

    #[DataProvider('reservedParameters')]
    public function test_reserved_parameters_are_refused(string $name): void
    {
        Http::fake();

        try {
            FatSecret::call('foods.search', [$name => 'x']);
            $this->fail('No exception was thrown.');
        } catch (InvalidArgumentException) {
            Http::assertNothingSent();
        }
    }

    /**
     * @return array<int, array{0: string}>
     */
    public static function reservedParameters(): array
    {
        return [['method'], ['METHOD'], ['format'], ['oauth_token'], ['oauth_consumer_key'], ['OAuth_Signature']];
    }

    /**
     * @param  array<array-key, mixed>  $params
     */
    #[DataProvider('badArguments')]
    public function test_bad_arguments_are_refused(string $method, array $params, ?string $token, ?string $secret): void
    {
        Http::fake();

        try {
            FatSecret::call($method, $params, $token, $secret);
            $this->fail('No exception was thrown.');
        } catch (InvalidArgumentException) {
            Http::assertNothingSent();
        }
    }

    /**
     * @return array<string, array{0: string, 1: array<array-key, mixed>, 2: ?string, 3: ?string}>
     */
    public static function badArguments(): array
    {
        return [
            'empty method' => [' ', [], null, null],
            'array value' => ['m', ['a' => ['b']], null, null],
            'object value' => ['m', ['a' => new \stdClass], null, null],
            'numeric name' => ['m', ['value'], null, null],
            'name with a leading space' => ['m', [' method' => 'x'], null, null],
            'reserved name with a dot' => ['m', ['oauth.token' => 'x'], null, null],
            'name that starts with a dot' => ['m', ['.a' => 'x'], null, null],
            'name with brackets' => ['m', ['a[b]' => 'x'], null, null],
            'empty name' => ['m', ['' => 'x'], null, null],
            'token without secret' => ['m', [], 'token', null],
            'secret without token' => ['m', [], null, 'secret'],
        ];
    }

    public function test_with_profile_refuses_empty_values(): void
    {
        $this->expectException(InvalidArgumentException::class);

        FatSecret::withProfile('token', '');
    }

    public function test_missing_credentials_throw_a_configuration_exception(): void
    {
        config(['fatsecret.secret' => null]);
        Http::fake();

        try {
            FatSecret::getIngredient(1);
            $this->fail('No exception was thrown.');
        } catch (ConfigurationException) {
            Http::assertNothingSent();
        }
    }

    #[DataProvider('unsafeConfiguration')]
    public function test_unsafe_configuration_is_refused(string $key, string $value): void
    {
        config([$key => $value]);
        Http::fake();

        try {
            FatSecret::getIngredient(1);
            $this->fail('No exception was thrown.');
        } catch (ConfigurationException) {
            Http::assertNothingSent();
        }
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function unsafeConfiguration(): array
    {
        return [
            'http base url' => ['fatsecret.base_url', 'http://platform.fatsecret.com/rest/server.api'],
            'empty base url' => ['fatsecret.base_url', ''],
            'base url without a host' => ['fatsecret.base_url', 'https://'],
            'base url with a query string' => ['fatsecret.base_url', 'https://platform.fatsecret.com/rest/server.api?a=b'],
            'unknown auth mode' => ['fatsecret.auth', 'basic'],
        ];
    }

    public function test_an_error_with_unexpected_types_is_an_api_exception(): void
    {
        Http::fake([self::BASE_URL => Http::response(['error' => ['code' => ['x'], 'message' => ['a' => 'b']]])]);

        try {
            FatSecret::getIngredient(1);
            $this->fail('No exception was thrown.');
        } catch (ApiException $e) {
            $this->assertSame(0, $e->getCode());
            $this->assertSame('{"a":"b"}', $e->getMessage());
        }
    }

    public function test_the_secrets_are_not_in_the_request_and_not_in_the_stack_frames_of_the_package(): void
    {
        Http::fake([self::BASE_URL => Http::response(['error' => ['code' => 8, 'message' => 'Invalid signature']])]);

        // Keep the arguments in stack traces, as a PHP installation without php.ini does.
        $previous = ini_set('zend.exception_ignore_args', '0');

        try {
            $this->app->make(\Braunson\FatSecret\FatSecret::class)
                ->withProfile('p-token', 'p-secret')
                ->call('weight.get', ['note' => 'p-param']);
            $this->fail('No exception was thrown.');
        } catch (ApiException $e) {
            $frames = array_values(array_filter(
                $e->getTrace(),
                fn (array $frame): bool => str_starts_with($frame['class'] ?? '', 'Braunson\\FatSecret\\')
                    && ! str_starts_with($frame['class'] ?? '', 'Braunson\\FatSecret\\Tests\\'),
            ));

            $this->assertNotEmpty($frames);
            $this->assertNotEmpty(array_filter($frames, fn (array $frame): bool => ($frame['args'] ?? []) !== []));

            $dump = print_r($frames, true);

            foreach (['consumer-secret', 'p-token', 'p-secret', 'p-param'] as $secret) {
                $this->assertStringNotContainsString($secret, $dump);
            }
        } finally {
            ini_set('zend.exception_ignore_args', (string) $previous);
        }

        Http::assertSent(function (Request $request): bool {
            $this->assertStringNotContainsString('consumer-secret', $request->body());
            $this->assertStringNotContainsString('p-secret', $request->body());
            $this->assertStringNotContainsString('?', $request->url());

            return true;
        });
    }
}
