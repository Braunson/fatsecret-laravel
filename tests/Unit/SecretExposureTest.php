<?php

declare(strict_types=1);

namespace Braunson\FatSecret\Tests\Unit;

use Braunson\FatSecret\Auth\OAuth1Signer;
use Braunson\FatSecret\Auth\OAuth2TokenProvider;
use Braunson\FatSecret\FatSecret;
use Braunson\FatSecret\Support\Endpoint;
use Braunson\FatSecret\Tests\TestCase;
use Exception;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Http\Client\Factory;
use PHPUnit\Framework\Attributes\DataProvider;

class SecretExposureTest extends TestCase
{
    /**
     * A client that is not connected to the application container (the container holds the configuration).
     */
    private function client(): FatSecret
    {
        $http = new Factory;
        $config = [
            'key' => 'consumer-key',
            'secret' => 'consumer-secret',
            'auth' => 'oauth2',
            'base_url' => self::BASE_URL,
            'oauth2' => ['client_id' => 'client-id', 'client_secret' => 'client-secret', 'token_url' => self::TOKEN_URL],
        ];

        return new FatSecret(
            $http,
            new OAuth1Signer($config['key'], $config['secret']),
            new OAuth2TokenProvider($http, new Repository(new ArrayStore), $config['oauth2']),
            $config,
        );
    }

    public function test_a_dump_of_the_client_does_not_show_secrets(): void
    {
        $client = $this->client()->withProfile('p-token', 'p-secret');
        $dump = print_r($client, true).var_export($client, true);

        $this->assertStringContainsString('consumer-key', $dump);

        foreach (['consumer-secret', 'client-secret', 'p-token', 'p-secret'] as $secret) {
            $this->assertStringNotContainsString($secret, $dump);
        }
    }

    public function test_the_client_cannot_be_serialized(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage("Serialization of 'SensitiveParameterValue' is not allowed");

        serialize($this->client());
    }

    #[DataProvider('timeouts')]
    public function test_a_timeout_that_is_not_positive_uses_the_default(mixed $value, int $expected): void
    {
        $this->assertSame($expected, Endpoint::timeout($value, 10));
    }

    /**
     * @return array<int, array{0: mixed, 1: int}>
     */
    public static function timeouts(): array
    {
        return [[0, 10], ['', 10], [null, 10], [-5, 10], ['abc', 10], [3, 3], ['30', 30]];
    }
}
