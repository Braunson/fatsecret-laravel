<?php

declare(strict_types=1);

namespace Braunson\FatSecret\Auth;

use Braunson\FatSecret\Exceptions\AuthenticationException;
use Braunson\FatSecret\Exceptions\ConfigurationException;
use Braunson\FatSecret\Exceptions\TransportException;
use Braunson\FatSecret\Support\Endpoint;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\RequestException;
use SensitiveParameter;
use SensitiveParameterValue;

/**
 * Gets and caches OAuth 2.0 access tokens (client credentials grant).
 */
class OAuth2TokenProvider
{
    /** Seconds before the expiry time at which the cached token is discarded. */
    private const EXPIRY_MARGIN = 60;

    public const DEFAULT_TOKEN_URL = 'https://oauth.fatsecret.com/connect/token';

    private readonly string $clientId;

    private readonly SensitiveParameterValue $clientSecret;

    private readonly string $scope;

    private readonly mixed $tokenUrl;

    private readonly int $timeout;

    private readonly int $connectTimeout;

    /**
     * @param  array<string, mixed>  $config  client_id, client_secret, scope, token_url, timeout, connect_timeout
     */
    public function __construct(
        private readonly HttpFactory $http,
        private readonly Cache $cache,
        #[SensitiveParameter] array $config,
    ) {
        $this->clientId = is_scalar($config['client_id'] ?? null) ? (string) $config['client_id'] : '';
        $this->clientSecret = new SensitiveParameterValue(
            is_scalar($config['client_secret'] ?? null) ? (string) $config['client_secret'] : ''
        );
        $this->scope = is_scalar($config['scope'] ?? null) ? trim((string) $config['scope']) : '';
        $this->tokenUrl = $config['token_url'] ?? self::DEFAULT_TOKEN_URL;
        $this->timeout = Endpoint::timeout($config['timeout'] ?? null, 10);
        $this->connectTimeout = Endpoint::timeout($config['connect_timeout'] ?? null, 5);
    }

    /**
     * Get an access token. A fresh token ignores and replaces the cached token.
     */
    public function token(bool $fresh = false): string
    {
        $key = $this->cacheKey();

        if (! $fresh && is_string($cached = $this->cache->get($key)) && $cached !== '') {
            return $cached;
        }

        [$token, $expiresIn] = $this->request();

        if ($expiresIn > self::EXPIRY_MARGIN) {
            $this->cache->put($key, $token, $expiresIn - self::EXPIRY_MARGIN);
        } else {
            $this->cache->forget($key);
        }

        return $token;
    }

    /**
     * Remove the cached token.
     */
    public function forget(): void
    {
        $this->cache->forget($this->cacheKey());
    }

    /**
     * @return array{0: string, 1: int}
     */
    private function request(): array
    {
        $clientSecret = $this->clientSecret->getValue();

        if ($this->clientId === '' || $clientSecret === '') {
            throw new ConfigurationException(
                'The FatSecret OAuth 2.0 client ID and secret are not set. Set FATSECRET_CLIENT_ID and FATSECRET_CLIENT_SECRET.'
            );
        }

        $url = Endpoint::https($this->tokenUrl, 'token URL');

        try {
            $response = $this->http
                ->asForm()
                ->acceptJson()
                ->withBasicAuth($this->clientId, $clientSecret)
                ->withoutRedirecting()
                ->timeout($this->timeout)
                ->connectTimeout($this->connectTimeout)
                ->post($url, array_filter([
                    'grant_type' => 'client_credentials',
                    'scope' => $this->scope,
                ], fn (string $value): bool => $value !== ''));
        } catch (ConnectionException $e) {
            // The original exception is not chained: it holds the request with the credentials.
            throw new TransportException('The FatSecret token endpoint could not be reached: '.$e->getMessage());
        } catch (RequestException $e) {
            $status = $e->response->status();

            throw new TransportException("The FatSecret token request failed (HTTP {$status}).", $status);
        }

        $data = json_decode($response->body());
        $token = is_object($data) ? ($data->access_token ?? null) : null;

        if (! $response->successful() || ! is_string($token) || $token === '') {
            $reason = is_object($data) && is_string($data->error ?? null) ? ': '.$data->error : '';

            throw new AuthenticationException(
                "The FatSecret OAuth 2.0 token request failed (HTTP {$response->status()}){$reason}.",
                $response->status()
            );
        }

        return [$token, is_numeric($data->expires_in ?? null) ? (int) $data->expires_in : 0];
    }

    private function cacheKey(): string
    {
        return 'fatsecret:oauth2:'.hash('sha256', implode('|', [
            $this->clientId,
            $this->scope,
            is_string($this->tokenUrl) ? $this->tokenUrl : '',
        ]));
    }
}
