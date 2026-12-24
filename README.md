# FatSecret API for Laravel

[![tests](https://github.com/Braunson/fatsecret-laravel/actions/workflows/tests.yml/badge.svg?branch=main)](https://github.com/Braunson/fatsecret-laravel/actions/workflows/tests.yml)
[![Latest Version](https://img.shields.io/packagist/v/braunson/fatsecret-laravel.svg)](https://packagist.org/packages/braunson/fatsecret-laravel)
[![License](https://img.shields.io/packagist/l/braunson/fatsecret-laravel.svg)](LICENSE)

A Laravel client for the [FatSecret Platform API](https://platform.fatsecret.com/docs/guides): nutrition data for
foods, plus profiles, food diaries and weight management tools.

- OAuth 1.0 (signed requests) and OAuth 2.0 (bearer tokens, cached automatically)
- Can call every method of the FatSecret API
- Typed exceptions
- Uses the Laravel HTTP client, so `Http::fake()` works in your tests

> **Version 6 is a major release.** It needs PHP 8.2+ and Laravel 12 or 13. The public methods of version 5 still
> work. Read the [upgrade guide](UPGRADE.md) before you update.

## Requirements

| Package version | PHP   | Laravel       |
|-----------------|-------|---------------|
| 6.x             | 8.2+  | 12.x, 13.x    |
| 5.1             | 7.1+  | 5.6, 5.7, 5.8 |
| 5.0             | 5.4+  | 4.2+          |
| 4.x (`laravel4` branch) | 5.x | 4.x     |

Laravel 13 needs PHP 8.3 or later.

## Installation

```shell
composer require braunson/fatsecret-laravel
```

Laravel finds the service provider and the `FatSecret` facade automatically.

Add your credentials from <https://platform.fatsecret.com> to `.env`:

```dotenv
FATSECRET_KEY=your-consumer-key
FATSECRET_SECRET=your-consumer-secret
```

To change other settings, publish the configuration file:

```shell
php artisan vendor:publish --tag=fatsecret-config
```

## Quick start

```php
use Braunson\FatSecret\Facades\FatSecret;
use Illuminate\Support\Arr;

// Search foods
$result = FatSecret::searchFoods('chicken breast', page: 0, maxResults: 20);

// FatSecret returns one result as an object and more results as an array
foreach (Arr::wrap($result->foods->food ?? []) as $food) {
    echo $food->food_name;
}

// Get one food with its servings and nutrition values
$food = FatSecret::getFood(33691)->food;

// Search recipes
$recipes = FatSecret::searchRecipes('soup', options: ['calories.to' => 400]);

// Call any other API method
$types = FatSecret::call('recipe_types.get.v2');
```

Each call returns the JSON response of FatSecret as a `stdClass` object. You can also inject the client:

```php
use Braunson\FatSecret\FatSecret;

class FoodController
{
    public function show(FatSecret $fatSecret, int $id)
    {
        return response()->json($fatSecret->getFood($id));
    }
}
```

## Methods

The "Plan" column shows the FatSecret plan that a method needs. "Premier or higher" means Premier Free or
Premier. See [FatSecret plans](#fatsecret-plans).

| Method | FatSecret method | Plan |
|--------|------------------|------|
| `call(string $method, array $params = [], ?string $token = null, ?string $secret = null)` | Any method | Depends on the method |
| `withProfile(string $token, string $secret)` | Returns a client that makes its calls for a profile | All |
| `searchFoods(string $query, int $page = 0, int $maxResults = 20, array $options = [])` | `foods.search` | All |
| `searchFoodsDetailed(string $query, int $page = 0, int $maxResults = 20, array $options = [])` | `foods.search.v6` | **Premier or higher** |
| `getFood(int\|string $foodId, array $options = [])` | `food.get.v6` | All (the options: **Premier or higher**) |
| `autocompleteFoods(string $expression, int $maxResults = 4, ?string $region = null)` | `foods.autocomplete.v2` | **Premier or higher** |
| `findFoodByBarcode(string $barcode, array $options = [])` | `food.find_id_for_barcode.v3` | **Premier or higher** |
| `getFoodBrands(?string $startsWith = null, string $brandType = 'manufacturer', array $options = [])` | `food_brands.get.v2` | **Premier or higher** |
| `searchRecipes(?string $query = null, int $page = 0, int $maxResults = 20, array $options = [])` | `recipes.search.v3` | All |
| `getRecipe(int\|string $recipeId, array $options = [])` | `recipe.get.v2` | All |
| `dateInt(DateTimeInterface $date)` | Changes a date to the FatSecret date number | All |
| `searchIngredients(string $searchPhrase, int $page = 0, int $maxResults = 50)` | `foods.search` (version 5 name) | All |
| `getIngredient(int\|string $ingredientId)` | `food.get` (version 5 name, version 1 of the method) | All |
| `profileCreate(?string $userId = null)` | `profile.create` | All |
| `profileGetAuth(string $userId)` | `profile.get_auth` | All |
| `profileRequestScriptSessionKey(array $auth, int $expires = -1, int $consumeWithin = -1, ?string $permittedReferrerRegex = null, bool $cookie = false)` | `profile.request_script_session_key` (deprecated) | All |

See [docs/usage.md](docs/usage.md) for examples, profiles, error handling and testing.

## FatSecret plans

FatSecret has three plans. The plan of your account controls which methods you can call:

| Plan | Methods of this package |
|------|-------------------------|
| Basic | All methods that show "All" in the table above |
| Premier Free | Basic, and the **Premier or higher** methods and options. United States data only |
| Premier | Premier Free, and the `region` and `language` parameters (localization) |

- If your plan does not include a method, FatSecret returns an error and the package throws an `ApiException`.
- With OAuth 2.0, also ask for the scopes of your plan. For Premier Free and Premier:
  `FATSECRET_SCOPE="basic premier barcode"`.
- Image recognition and natural language processing are optional additions to the Premier plans. This package
  has no methods for them.

## Authentication

The default mode is OAuth 1.0. Each request is signed with your consumer secret.

To use OAuth 2.0, set:

```dotenv
FATSECRET_AUTH=oauth2
FATSECRET_CLIENT_ID=your-client-id
FATSECRET_CLIENT_SECRET=your-client-secret
FATSECRET_SCOPE=basic
```

The package gets a token, keeps it in your cache until shortly before it expires, and gets a new token when
FatSecret rejects the old one. FatSecret gives tokens only to the IP addresses that you registered for your
application.

The `profile.*` methods, and all calls with a profile token, always use OAuth 1.0. FatSecret does not accept
OAuth 2.0 for them. If you use OAuth 2.0 and profiles together, set `FATSECRET_KEY` and `FATSECRET_SECRET` too.

See [docs/configuration.md](docs/configuration.md) for all options.

## Error handling

The exceptions of the package extend `Braunson\FatSecret\FatSecretException`. Only an `ApiException` has a
FatSecret error code in `getCode()`. The other exceptions have the code 0.

```php
use Braunson\FatSecret\Exceptions\ApiException;
use Braunson\FatSecret\FatSecretException;

try {
    $food = FatSecret::getFood($id);
} catch (ApiException $e) {
    // FatSecret returned an error. $e->getCode() is the FatSecret error code.
} catch (FatSecretException $e) {
    // Configuration, authentication or network problem.
}
```

| Exception | Cause |
|-----------|-------|
| `Exceptions\ApiException` | FatSecret returned an [error code](https://platform.fatsecret.com/docs/guides/error-codes) |
| `Exceptions\AuthenticationException` | The OAuth 2.0 token request failed (`$e->status` is the HTTP status) |
| `Exceptions\ConfigurationException` | Credentials are missing, the auth mode is not valid, or a URL is not an HTTPS URL |
| `Exceptions\TransportException` | Network failure, timeout, HTTP error status, or a response that is not valid (`$e->status` is the HTTP status, or `null`) |
| `InvalidArgumentException` | A parameter name is reserved or not valid, or a value is not a scalar value |

## Testing and development

```shell
composer install
composer test      # PHPUnit
composer lint      # Pint
composer analyse   # PHPStan
```

## Documentation

- [Usage](docs/usage.md)
- [Configuration](docs/configuration.md)
- [Upgrade guide](UPGRADE.md)
- [Changelog](CHANGELOG.md)
- [Security policy](SECURITY.md)

## Contributing

Bug reports and pull requests are welcome at <https://github.com/Braunson/fatsecret-laravel>. Add tests for your
change and make sure that `composer test`, `composer lint` and `composer analyse` pass.

## License

MIT. See [LICENSE](LICENSE). This package is not an official FatSecret release.
