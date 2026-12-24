# Changelog

All notable changes to this package are in this file. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the package uses
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [6.0.0] - 2026-12-24

A new implementation for current PHP and Laravel versions. **This release has breaking changes.** See the
[upgrade guide](UPGRADE.md).

### Added

- Support for Laravel 12 and 13.
- OAuth 2.0 (client credentials) with automatic token caching and one retry when FatSecret rejects a token.
- `FatSecret::call()` to call any FatSecret API method.
- `searchFoods()`, `getFood()` (`food.get.v6`), `searchRecipes()` and `getRecipe()`.
- Methods for the Premier Free and Premier plans: `searchFoodsDetailed()` (`foods.search.v6`),
  `autocompleteFoods()`, `findFoodByBarcode()` and `getFoodBrands()`.
- Support for Guzzle 8.
- `FatSecret::dateInt()` to change a date to the FatSecret date number.
- `FatSecret::withProfile()` for calls that are made for a profile.
- Exception classes `ApiException`, `AuthenticationException`, `ConfigurationException` and `TransportException`.
  All extend `FatSecretException`.
- Facade `Braunson\FatSecret\Facades\FatSecret` with IDE method hints.
- The version 5.0 names `Braunson\FatSecret\Facade`, `FatSecretServiceProvider` and `services.fatsecret.*`
  continue to work.
- Configuration options for the auth mode, OAuth 2.0, the URLs and the timeouts.
- GitHub Actions workflow, Pint and PHPStan (level 8).

### Changed

- **Breaking:** PHP 8.2 or later and Laravel 12 or 13 are necessary.
- **Breaking:** requests are sent with the Laravel HTTP client.
- **Breaking:** network failures, responses that are not valid and HTTP error statuses throw `TransportException`.
  They returned `null` before.
- **Breaking:** missing credentials throw `ConfigurationException`.
- **Breaking:** the facade methods of version 5.0 with arguments by reference, and `GetKey()`, `SetKey()`,
  `GetSecret()` and `SetSecret()`, are not available. `searchIngredients()` and `getIngredient()` return objects
  (version 5.0 returned arrays).
- The `profile.*` methods are always signed with OAuth 1.0.
- `TransportException` and `AuthenticationException` have the HTTP status in the `status` property.
- **Breaking:** parameters named `method` or `format`, or that start with `oauth_`, are refused. Parameter names
  must have only letters, digits, underscores and dots.
- `null` parameters are not sent.
- The last four arguments of `profileRequestScriptSessionKey()` are optional.
- The default branch is `main`.

### Deprecated

- `Braunson\FatSecret\Facades\Facade`. Use `Braunson\FatSecret\Facades\FatSecret`.
- `profileRequestScriptSessionKey()`. FatSecret removed the method from its documentation.

### Removed

- **Breaking:** the classes `Curl`, `FatSecretApi`, `UrlBuilder`, `OAuthBase`, `NonceFactory` and
  `TimestampFactory`.
- Support for PHP 7 and Laravel 5.
- Travis CI configuration.

### Fixed

- The service provider called `Application::share()`, which Laravel removed in version 5.4.
- OAuth 1.0 signatures were wrong for values that need percent-encoding, for example a search phrase with a space.
- `profileRequestScriptSessionKey()` sent wrong parameter names and ignored the profile token and secret.

### Security

- The nonce comes from a cryptographically secure random source. It was `md5(uniqid())`.
- Secret parameters of the package are marked as sensitive, so that the stack frames of the package do not show
  them. The package objects keep them in `SensitiveParameterValue` objects and cannot be serialized.
- Exceptions do not chain the HTTP client exception, because it holds the request with its credentials.
- Parameter names are validated.
- HTTPS is mandatory for the API URL and the token URL, and redirects are not followed.
- Requests have connection and response timeouts.
- Method parameters cannot replace OAuth parameters.

## [5.1.0] and earlier

See the [commit history](https://github.com/Braunson/fatsecret-laravel/commits/main).
