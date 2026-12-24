<?php

declare(strict_types=1);

namespace Braunson\FatSecret;

use Braunson\FatSecret\Auth\OAuth1Signer;
use Braunson\FatSecret\Auth\OAuth2TokenProvider;
use Braunson\FatSecret\Exceptions\ApiException;
use Braunson\FatSecret\Exceptions\ConfigurationException;
use Braunson\FatSecret\Exceptions\TransportException;
use Braunson\FatSecret\Support\Endpoint;
use DateTimeInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use InvalidArgumentException;
use SensitiveParameter;
use SensitiveParameterValue;
use stdClass;
use Stringable;

class FatSecret
{
    public const AUTH_OAUTH1 = 'oauth1';

    public const AUTH_OAUTH2 = 'oauth2';

    public const DEFAULT_BASE_URL = 'https://platform.fatsecret.com/rest/server.api';

    /** The FatSecret error code for an OAuth 2.0 token that is not valid. */
    private const INVALID_TOKEN = 13;

    private readonly mixed $authMode;

    private readonly mixed $baseUrl;

    private readonly int $timeout;

    private readonly int $connectTimeout;

    /** The profile token and secret, in this sequence. */
    private ?SensitiveParameterValue $profile = null;

    /**
     * @param  array<string, mixed>  $config  auth, base_url, timeout, connect_timeout
     */
    public function __construct(
        private readonly HttpFactory $http,
        private readonly OAuth1Signer $signer,
        private readonly OAuth2TokenProvider $tokens,
        #[SensitiveParameter] array $config = [],
    ) {
        // Only these values are kept. The secrets stay out of this object.
        $this->authMode = $config['auth'] ?? self::AUTH_OAUTH1;
        $this->baseUrl = $config['base_url'] ?? null;
        $this->timeout = Endpoint::timeout($config['timeout'] ?? null, 10);
        $this->connectTimeout = Endpoint::timeout($config['connect_timeout'] ?? null, 5);
    }

    /**
     * Get a client that makes its calls for a profile (OAuth 1.0 delegated calls).
     */
    public function withProfile(#[SensitiveParameter] string $token, #[SensitiveParameter] string $secret): static
    {
        if ($token === '' || $secret === '') {
            throw new InvalidArgumentException('The profile token and the profile secret are necessary.');
        }

        $client = clone $this;
        $client->profile = new SensitiveParameterValue([$token, $secret]);

        return $client;
    }

    /**
     * Call a FatSecret API method and return the decoded JSON response.
     *
     * @param  string  $method  The API method, for example "foods.search"
     * @param  array<string, mixed>  $params  The method parameters (null values are not sent)
     * @param  string|null  $token  The profile token for a delegated call
     * @param  string|null  $secret  The profile secret for a delegated call
     *
     * @throws FatSecretException
     */
    public function call(
        string $method,
        #[SensitiveParameter] array $params = [],
        #[SensitiveParameter] ?string $token = null,
        #[SensitiveParameter] ?string $secret = null,
    ): stdClass {
        if (trim($method) === '') {
            throw new InvalidArgumentException('The API method name is necessary.');
        }

        if (blank($token) !== blank($secret)) {
            throw new InvalidArgumentException('Give the profile token and the profile secret together.');
        }

        if (blank($token)) {
            [$token, $secret] = $this->profile?->getValue() ?? [null, null];
        }

        $payload = ['method' => $method, 'format' => 'json'] + $this->prepare($params);
        $url = Endpoint::https($this->baseUrl ?? self::DEFAULT_BASE_URL, 'base URL');

        // FatSecret accepts only OAuth 1.0 for profile calls and for the profile methods.
        $signed = $token !== null || str_starts_with(strtolower(trim($method)), 'profile.');

        if ($this->authMode() === self::AUTH_OAUTH1 || $signed) {
            return $this->decode($this->send($url, $this->signer->sign('POST', $url, $payload, $token, $secret)));
        }

        try {
            return $this->decode($this->send($url, $payload, $this->tokens->token()));
        } catch (ApiException $e) {
            if ($e->getCode() !== self::INVALID_TOKEN) {
                throw $e;
            }
        }

        // The cached token is not valid any more: get a new token and try one more time.
        return $this->decode($this->send($url, $payload, $this->tokens->token(fresh: true)));
    }

    /**
     * Create a new profile with a user specified ID.
     *
     * Plan: all plans (Basic, Premier Free, Premier).
     *
     * @param  string|null  $userId  Your ID for the new profile (null if you do not use your own IDs)
     */
    public function profileCreate(?string $userId = null): stdClass
    {
        return $this->call('profile.create', ['user_id' => $userId]);
    }

    /**
     * Get the auth details (token and secret) of a profile.
     *
     * Plan: all plans (Basic, Premier Free, Premier).
     *
     * @param  string  $userId  Your ID for the profile
     */
    public function profileGetAuth(string $userId): stdClass
    {
        return $this->call('profile.get_auth', ['user_id' => $userId]);
    }

    /**
     * Create a new session for JavaScript API users.
     *
     * @deprecated FatSecret removed this method from its documentation. Use call() for current methods.
     *
     * @param  array<string, string>  $auth  ['user_id' => '...'] or ['token' => '...', 'secret' => '...']
     * @param  int  $expires  Minutes before the session expires (less than 0 = FatSecret default)
     * @param  int  $consumeWithin  Minutes in which the session must be started (less than 0 = FatSecret default)
     * @param  string|null  $permittedReferrerRegex  A domain restriction for the session
     * @param  bool  $cookie  Request the cookie format of the session key
     */
    public function profileRequestScriptSessionKey(
        #[SensitiveParameter] array $auth,
        int $expires = -1,
        int $consumeWithin = -1,
        ?string $permittedReferrerRegex = null,
        bool $cookie = false,
    ): stdClass {
        return $this->call(
            'profile.request_script_session_key',
            [
                'user_id' => $auth['user_id'] ?? null,
                'expires' => $expires > -1 ? $expires : null,
                'consume_within' => $consumeWithin > -1 ? $consumeWithin : null,
                'permitted_referrer_regex' => $permittedReferrerRegex ?: null,
                'cookie' => $cookie ? 'true' : null,
            ],
            $auth['token'] ?? null,
            $auth['secret'] ?? null,
        );
    }

    /**
     * Search foods (foods.search).
     *
     * Plan: all plans (Basic, Premier Free, Premier).
     * Premier or higher: searchFoodsDetailed() gives more data for each food.
     *
     * @param  string  $query  The phrase to search for
     * @param  int  $page  The zero-based page number
     * @param  int  $maxResults  The number of results for each page (FatSecret permits a maximum of 50)
     * @param  array<string, mixed>  $options  More parameters. Premier or higher: generic_description.
     *                                         Paid Premier with localization: region and language.
     */
    public function searchFoods(string $query, int $page = 0, int $maxResults = 20, array $options = []): stdClass
    {
        return $this->call('foods.search', [
            'search_expression' => $query,
            'page_number' => $page,
            'max_results' => $maxResults,
        ] + $options);
    }

    /**
     * Search foods and get the servings of each food in the same response (foods.search.v6).
     *
     * Plan: Premier or higher (Premier Free, Premier). OAuth 2.0 scope: premier.
     * The response has a different structure from searchFoods(): its top property is foods_search.
     *
     * @param  string  $query  The phrase to search for
     * @param  int  $page  The zero-based page number
     * @param  int  $maxResults  The number of results for each page (FatSecret permits a maximum of 50)
     * @param  array<string, mixed>  $options  More parameters, for example food_type, flag_default_serving,
     *                                         include_food_images, include_food_attributes,
     *                                         include_food_classification_data and include_nutrient_content_tags.
     *                                         Paid Premier with localization: region and language.
     */
    public function searchFoodsDetailed(string $query, int $page = 0, int $maxResults = 20, array $options = []): stdClass
    {
        return $this->call('foods.search.v6', [
            'search_expression' => $query,
            'page_number' => $page,
            'max_results' => $maxResults,
        ] + $options);
    }

    /**
     * Get a food with its servings (food.get.v6).
     *
     * Plan: all plans (Basic, Premier Free, Premier).
     * All the parameters in $options need Premier or higher.
     *
     * @param  array<string, mixed>  $options  Premier or higher: flag_default_serving, include_food_images,
     *                                         include_food_attributes, include_food_classification_data and
     *                                         include_nutrient_content_tags. Paid Premier with localization:
     *                                         region and language.
     */
    public function getFood(int|string $foodId, array $options = []): stdClass
    {
        return $this->call('food.get.v6', ['food_id' => $foodId] + $options);
    }

    /**
     * Get search suggestions for the start of a phrase (foods.autocomplete.v2).
     *
     * Plan: Premier or higher (Premier Free, Premier). OAuth 2.0 scope: premier.
     *
     * @param  int  $maxResults  The number of suggestions (FatSecret permits a maximum of 10)
     * @param  string|null  $region  Paid Premier with localization only
     */
    public function autocompleteFoods(string $expression, int $maxResults = 4, ?string $region = null): stdClass
    {
        return $this->call('foods.autocomplete.v2', [
            'expression' => $expression,
            'max_results' => $maxResults,
            'region' => $region,
        ]);
    }

    /**
     * Find the food for a barcode (food.find_id_for_barcode.v3).
     *
     * Plan: Premier or higher (Premier Free, Premier). OAuth 2.0 scopes: premier and barcode.
     *
     * UPC-A, EAN-8 and EAN-13 barcodes are changed to GTIN-13. Change a UPC-E barcode to UPC-A first.
     *
     * @param  array<string, mixed>  $options  More parameters, for example flag_default_serving and
     *                                         include_food_attributes. Paid Premier with localization:
     *                                         region and language.
     */
    public function findFoodByBarcode(string $barcode, array $options = []): stdClass
    {
        $digits = preg_replace('/[\s-]/', '', $barcode) ?? '';

        if (preg_match('/\A\d{8,13}\z/', $digits) !== 1) {
            throw new InvalidArgumentException('The barcode must have 8 to 13 digits.');
        }

        return $this->call('food.find_id_for_barcode.v3', [
            'barcode' => str_pad($digits, 13, '0', STR_PAD_LEFT),
        ] + $options);
    }

    /**
     * Get the food brands (food_brands.get.v2).
     *
     * Plan: Premier or higher (Premier Free, Premier). OAuth 2.0 scope: premier.
     *
     * @param  string|null  $startsWith  The first characters of the brand name (null for the most popular brands)
     * @param  string  $brandType  "manufacturer", "restaurant" or "supermarket"
     * @param  array<string, mixed>  $options  Paid Premier with localization: region and language
     */
    public function getFoodBrands(?string $startsWith = null, string $brandType = 'manufacturer', array $options = []): stdClass
    {
        return $this->call('food_brands.get.v2', [
            'starts_with' => $startsWith,
            'brand_type' => $brandType,
        ] + $options);
    }

    /**
     * Search recipes (recipes.search.v3).
     *
     * Plan: all plans (Basic, Premier Free, Premier).
     *
     * @param  string|null  $query  The phrase to search for (null for all recipes)
     * @param  int  $page  The zero-based page number
     * @param  int  $maxResults  The number of results for each page (FatSecret permits a maximum of 50)
     * @param  array<string, mixed>  $options  More parameters, for example recipe_types, must_have_images,
     *                                         'calories.from', 'calories.to', 'prep_time.to' and sort_by.
     *                                         Paid Premier with localization: region.
     */
    public function searchRecipes(?string $query = null, int $page = 0, int $maxResults = 20, array $options = []): stdClass
    {
        return $this->call('recipes.search.v3', [
            'search_expression' => $query,
            'page_number' => $page,
            'max_results' => $maxResults,
        ] + $options);
    }

    /**
     * Get a recipe with its ingredients and directions (recipe.get.v2).
     *
     * Plan: all plans (Basic, Premier Free, Premier).
     *
     * @param  array<string, mixed>  $options  Paid Premier with localization: region
     */
    public function getRecipe(int|string $recipeId, array $options = []): stdClass
    {
        return $this->call('recipe.get.v2', ['recipe_id' => $recipeId] + $options);
    }

    /**
     * Change a date to the FatSecret date format: the number of days since 1 January 1970.
     *
     * The calendar date of the object is used. Its time and time zone are ignored.
     */
    public static function dateInt(DateTimeInterface $date): int
    {
        return intdiv((int) gmmktime(0, 0, 0, (int) $date->format('n'), (int) $date->format('j'), (int) $date->format('Y')), 86400);
    }

    /**
     * Search foods by phrase, page and max results (foods.search). This is the version 5 name of searchFoods().
     *
     * Plan: all plans (Basic, Premier Free, Premier).
     *
     * @param  string  $searchPhrase  The phrase to search for
     * @param  int  $page  The zero-based page number
     * @param  int  $maxResults  The number of results for each page (FatSecret permits a maximum of 50)
     */
    public function searchIngredients(string $searchPhrase, int $page = 0, int $maxResults = 50): stdClass
    {
        return $this->call('foods.search', [
            'page_number' => $page,
            'max_results' => $maxResults,
            'search_expression' => $searchPhrase,
        ]);
    }

    /**
     * Get a food by ID (food.get). This is the version 5 method: it uses version 1 of the FatSecret method,
     * so that the response does not change. Use getFood() in new code.
     *
     * Plan: all plans (Basic, Premier Free, Premier).
     */
    public function getIngredient(int|string $ingredientId): stdClass
    {
        return $this->call('food.get', ['food_id' => $ingredientId]);
    }

    /**
     * Validate the method parameters and change them to strings.
     *
     * @param  array<array-key, mixed>  $params
     * @return array<string, string>
     */
    private function prepare(#[SensitiveParameter] array $params): array
    {
        $prepared = [];

        foreach ($params as $name => $value) {
            if (! is_string($name) || preg_match('/\A[a-z][a-z0-9_.]*\z/i', $name) !== 1) {
                throw new InvalidArgumentException(
                    'A parameter name must start with a letter and have only letters, digits, underscores and dots.'
                );
            }

            $lower = str_replace('.', '_', strtolower($name));

            if ($lower === 'method' || $lower === 'format' || str_starts_with($lower, 'oauth_')) {
                throw new InvalidArgumentException("The parameter [{$name}] is reserved and cannot be set.");
            }

            if ($value === null) {
                continue;
            }

            if (is_bool($value)) {
                $value = $value ? 'true' : 'false';
            }

            if (! is_scalar($value) && ! $value instanceof Stringable) {
                throw new InvalidArgumentException("The parameter [{$name}] must be a scalar value.");
            }

            $prepared[$name] = (string) $value;
        }

        return $prepared;
    }

    /**
     * @param  array<string, string>  $payload
     */
    private function send(string $url, #[SensitiveParameter] array $payload, #[SensitiveParameter] ?string $bearer = null): Response
    {
        $request = $this->http
            ->asForm()
            ->acceptJson()
            ->withoutRedirecting()
            ->timeout($this->timeout)
            ->connectTimeout($this->connectTimeout);

        if ($bearer !== null) {
            $request = $request->withToken($bearer);
        }

        try {
            return $request->post($url, $payload);
        } catch (ConnectionException $e) {
            // The original exception is not chained: it holds the request with the token and the signature.
            throw new TransportException('The FatSecret API could not be reached: '.$e->getMessage());
        } catch (RequestException $e) {
            $status = $e->response->status();

            throw new TransportException("The FatSecret API request failed (HTTP {$status}).", $status);
        }
    }

    private function decode(Response $response): stdClass
    {
        $data = json_decode($response->body());

        if (! $data instanceof stdClass) {
            throw new TransportException(
                "The FatSecret API returned a response that is not a JSON object (HTTP {$response->status()}).",
                $response->status()
            );
        }

        if (isset($data->error)) {
            $error = $data->error;

            $message = is_object($error) ? ($error->message ?? 'Unknown error') : $error;
            $code = is_object($error) ? ($error->code ?? 0) : 0;

            throw new ApiException(
                is_string($message) ? $message : (string) json_encode($message),
                is_numeric($code) ? (int) $code : 0
            );
        }

        if (! $response->successful()) {
            throw new TransportException(
                "The FatSecret API returned HTTP status {$response->status()}.",
                $response->status()
            );
        }

        return $data;
    }

    private function authMode(): string
    {
        $mode = is_string($this->authMode) ? strtolower(trim($this->authMode)) : '';

        if ($mode !== self::AUTH_OAUTH1 && $mode !== self::AUTH_OAUTH2) {
            throw new ConfigurationException('The FatSecret auth mode must be "oauth1" or "oauth2".');
        }

        return $mode;
    }
}
