<?php

declare(strict_types=1);

namespace Braunson\FatSecret\Tests\Unit;

use Braunson\FatSecret\Auth\OAuth1Signer;
use Braunson\FatSecret\Exceptions\ConfigurationException;
use Braunson\FatSecret\Tests\TestCase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;

class OAuth1SignerTest extends TestCase
{
    /**
     * The example of the OAuth Core 1.0 specification (appendix A.5).
     */
    public function test_it_makes_the_signature_of_the_oauth_specification_example(): void
    {
        $signer = new OAuth1Signer('dpf43f3p2l4k3l03', 'kd94hf93k423kf44');

        $signed = $signer->sign(
            'GET',
            'http://photos.example.net/photos',
            ['file' => 'vacation.jpg', 'size' => 'original'],
            'nnch734d00sl2jdk',
            'pfkkdhi9sl3r4s00',
            'kllo9940pd9333jh',
            1191242096,
        );

        $this->assertSame('tR3+Ty81lMeYAr/Fid0kMTYa/WM=', $signed['oauth_signature']);
        $this->assertSame('nnch734d00sl2jdk', $signed['oauth_token']);
        $this->assertSame('HMAC-SHA1', $signed['oauth_signature_method']);
        $this->assertSame('1.0', $signed['oauth_version']);
    }

    public function test_the_base_string_uses_rfc_3986_encoding_and_sorted_parameters(): void
    {
        $signer = new OAuth1Signer('key', 'secret');

        $base = $signer->baseString('post', 'https://example.com/api', [
            'b' => 'two words',
            'a' => 'x+y~z',
            'A' => '1',
        ]);

        $this->assertSame(
            'POST&https%3A%2F%2Fexample.com%2Fapi&A%3D1%26a%3Dx%252By~z%26b%3Dtwo%2520words',
            $base
        );
    }

    public function test_it_signs_without_a_token(): void
    {
        $signed = (new OAuth1Signer('key', 'secret'))->sign('POST', 'https://example.com', ['a' => 'b'], null, null, 'n', 1);

        $this->assertArrayNotHasKey('oauth_token', $signed);
        $this->assertSame(
            base64_encode(hash_hmac('sha1', 'POST&https%3A%2F%2Fexample.com&a%3Db%26oauth_consumer_key%3Dkey%26oauth_nonce%3Dn%26oauth_signature_method%3DHMAC-SHA1%26oauth_timestamp%3D1%26oauth_version%3D1.0', 'secret&', true)),
            $signed['oauth_signature']
        );
    }

    public function test_it_makes_a_new_random_nonce_and_the_current_timestamp(): void
    {
        Carbon::setTestNow(Carbon::createFromTimestamp(1700000000));

        $signer = new OAuth1Signer('key', 'secret');
        $first = $signer->sign('POST', 'https://example.com', []);
        $second = $signer->sign('POST', 'https://example.com', []);

        $this->assertSame('1700000000', $first['oauth_timestamp']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $first['oauth_nonce']);
        $this->assertNotSame($first['oauth_nonce'], $second['oauth_nonce']);
    }

    #[DataProvider('badCredentials')]
    public function test_it_refuses_to_sign_without_credentials(?string $key, ?string $secret): void
    {
        $this->expectException(ConfigurationException::class);

        (new OAuth1Signer($key, $secret))->sign('POST', 'https://example.com', []);
    }

    /**
     * @return array<string, array{0: ?string, 1: ?string}>
     */
    public static function badCredentials(): array
    {
        return [
            'no key' => [null, 'secret'],
            'no secret' => ['key', null],
            'empty key' => ['', 'secret'],
            'version 5 placeholder key' => ['YOUR-API-KEY', 'secret'],
            'version 5 placeholder secret' => ['key', 'YOUR-API-SECRET'],
        ];
    }
}
