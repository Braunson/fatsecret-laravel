<?php

declare(strict_types=1);

namespace Braunson\FatSecret\Support;

use Braunson\FatSecret\Exceptions\ConfigurationException;

/**
 * @internal
 */
final class Endpoint
{
    /**
     * Make sure that a configured URL is an HTTPS URL with a host.
     *
     * A query string is refused, because the OAuth 1.0 signature does not include it.
     */
    public static function https(mixed $url, string $name): string
    {
        $url = is_string($url) ? trim($url) : '';
        $parts = parse_url($url);

        if (! is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' || ($parts['host'] ?? '') === ''
            || isset($parts['query']) || isset($parts['fragment'])) {
            throw new ConfigurationException(
                "The FatSecret {$name} must be an HTTPS URL without a query string or a fragment."
            );
        }

        return $url;
    }

    /**
     * Get a timeout in seconds. A value that is not positive gives the default.
     */
    public static function timeout(mixed $seconds, int $default): int
    {
        return is_numeric($seconds) && (int) $seconds > 0 ? (int) $seconds : $default;
    }
}
