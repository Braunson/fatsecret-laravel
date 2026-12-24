<?php

declare(strict_types=1);

namespace Braunson\FatSecret\Auth;

use Braunson\FatSecret\Exceptions\ConfigurationException;
use SensitiveParameter;
use SensitiveParameterValue;

/**
 * Signs requests with OAuth 1.0 (HMAC-SHA1), as RFC 5849 specifies.
 */
class OAuth1Signer
{
    private readonly string $consumerKey;

    private readonly SensitiveParameterValue $consumerSecret;

    public function __construct(?string $consumerKey, #[SensitiveParameter] ?string $consumerSecret)
    {
        $this->consumerKey = (string) $consumerKey;
        $this->consumerSecret = new SensitiveParameterValue((string) $consumerSecret);
    }

    /**
     * Add the OAuth parameters and the signature to the request parameters.
     *
     * @param  array<string, string>  $params
     * @return array<string, string>
     */
    public function sign(
        string $httpMethod,
        string $url,
        #[SensitiveParameter] array $params,
        #[SensitiveParameter] ?string $token = null,
        #[SensitiveParameter] ?string $tokenSecret = null,
        ?string $nonce = null,
        ?int $timestamp = null,
    ): array {
        $consumerSecret = $this->consumerSecret->getValue();

        if (trim($this->consumerKey) === '' || trim($consumerSecret) === ''
            || $this->consumerKey === 'YOUR-API-KEY' || $consumerSecret === 'YOUR-API-SECRET') {
            throw new ConfigurationException(
                'The FatSecret consumer key and secret are not set. Set FATSECRET_KEY and FATSECRET_SECRET.'
            );
        }

        $params += [
            'oauth_consumer_key' => $this->consumerKey,
            'oauth_nonce' => $nonce ?? bin2hex(random_bytes(16)),
            'oauth_signature_method' => 'HMAC-SHA1',
            'oauth_timestamp' => (string) ($timestamp ?? now()->getTimestamp()),
            'oauth_version' => '1.0',
        ];

        if ($token !== null && $token !== '') {
            $params['oauth_token'] = $token;
        }

        unset($params['oauth_signature']);

        $key = rawurlencode($consumerSecret).'&'.rawurlencode((string) $tokenSecret);

        $params['oauth_signature'] = base64_encode(
            hash_hmac('sha1', $this->baseString($httpMethod, $url, $params), $key, true)
        );

        return $params;
    }

    /**
     * Make the signature base string.
     *
     * @param  array<string, string>  $params
     */
    public function baseString(string $httpMethod, string $url, #[SensitiveParameter] array $params): string
    {
        $pairs = [];

        foreach ($params as $name => $value) {
            $pairs[] = [rawurlencode((string) $name), rawurlencode((string) $value)];
        }

        // Sort by the encoded name, then by the encoded value (byte order).
        usort($pairs, fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        $normalized = implode('&', array_map(fn (array $pair): string => $pair[0].'='.$pair[1], $pairs));

        return strtoupper($httpMethod).'&'.rawurlencode($url).'&'.rawurlencode($normalized);
    }
}
