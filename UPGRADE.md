# Upgrade guide

## From 5.x to 6.0

Version 6 is a new implementation. It is a **major release with breaking changes**, but the public methods of
version 5 are still there. Most applications must only update PHP, Laravel and the package.

### 1. Requirements (breaking)

| | 5.x | 6.0 |
|---|---|---|
| PHP | 7.1+ (5.0.x: 5.4+) | 8.2+ (8.3+ for Laravel 13) |
| Laravel | 5.6 to 5.8 (5.0.x: 4.2+) | 12.x and 13.x |

Laravel 6 to 11 are not supported by any version.

```shell
composer require braunson/fatsecret-laravel:^6.0
```

### 2. What continues to work

- The `FatSecret` facade alias and the `fatsecret` container name.
- The facade class `Braunson\FatSecret\Facades\Facade` (deprecated, use `Braunson\FatSecret\Facades\FatSecret`).
- `Braunson\FatSecret\ServiceProvider`. You can remove the manual entries from `config/app.php`, because Laravel
  finds the provider and the alias automatically.
- The `FATSECRET_KEY` and `FATSECRET_SECRET` environment variables, and a `config/fatsecret.php` file that you
  published with version 5.
- These methods, with the same arguments in the same sequence. They return the decoded JSON as an object, as in
  version 5.1 (for 5.0.x, see section 5):
  - `profileCreate($userId = null)`
  - `profileGetAuth($userId)`
  - `profileRequestScriptSessionKey($auth, $expires, $consumeWithin, $permittedReferrerRegex, $cookie)`
  - `searchIngredients($searchPhrase, $page = 0, $maxResults = 50)`
  - `getIngredient($ingredientId)`
- `catch (Braunson\FatSecret\FatSecretException $e)`. `$e->getCode()` is the FatSecret error code for API errors.

### 3. Removed classes (breaking)

These internal classes do not exist any more. The package now uses the Laravel HTTP client.

| Removed | Replacement |
|---------|-------------|
| `Curl` | Laravel HTTP client (`Http::fake()` in tests) |
| `FatSecretApi::executeMethod($name, $params, $token, $secret)` | `FatSecret::call($name, $params, $token, $secret)` |
| `UrlBuilder`, `OAuthBase`, `NonceFactory`, `TimestampFactory` | `Braunson\FatSecret\Auth\OAuth1Signer` |

If your tests made mocks of `Curl` or `FatSecretApi`, use `Http::fake()` or make a mock of
`Braunson\FatSecret\FatSecret`.

### 4. Behaviour changes

- **Errors that were silent now throw an exception.** A network failure, a response that is not JSON, or an HTTP
  error status throws `Exceptions\TransportException`. Version 5 returned `null`.
- **Missing credentials throw `Exceptions\ConfigurationException`** when you make a call. The placeholder values
  `YOUR-API-KEY` and `YOUR-API-SECRET` of the version 5 configuration file are treated as missing.
- **Reserved parameters are refused.** `call()` throws `InvalidArgumentException` if a parameter is named `method`
  or `format`, or starts with `oauth_`, or has characters other than letters, digits, underscores and dots. Version 5
  let method parameters replace them.
- **`null` parameters are not sent.** For example, `profileCreate()` without an ID sends no `user_id`.
- **The URLs must use HTTPS.**
- **The client cannot be serialized.** Do not keep it in a property of a queued job. Resolve it in `handle()`.
- **`profileRequestScriptSessionKey()` is corrected.** Version 5 sent `expires` only when it was negative, used the
  wrong names `consumeWithin` and `permitted_referred_regex`, and ignored the `token` and `secret` of `$auth`.
  Version 6 sends `expires`, `consume_within` and `permitted_referrer_regex` and signs with the profile token.
  The last four arguments are now optional. FatSecret removed this method from its documentation, so it is
  deprecated.
- **OAuth 1.0 signatures follow RFC 5849.** Version 5 made a wrong signature for some values (for example a search
  phrase with a space). Such calls now work.
- **Return types.** The methods have the return type `stdClass`. A parameter type that was wrong now throws a
  `TypeError`. For example, `getIngredient(null)` throws a `TypeError`.
- **Argument errors are not a `FatSecretException`.** They throw `InvalidArgumentException`, for example when
  `$auth` has a `token` but no `secret`.
- **Exception codes.** Only `Exceptions\ApiException` has a FatSecret error code in `getCode()`. The other
  exceptions have the code 0, and the HTTP status is in `$e->status`.
- **Cached configuration.** Run `php artisan config:clear` after the update.

### 5. From 5.0.x: methods with arguments by reference (breaking)

Versions 5.0 and 5.0.1 had a different class. If you update from them, change these calls. (Version 5.1.0 could
not start on Laravel 5.4 or later, so many applications stayed on 5.0.x.)

| 5.0.x | 6.0 |
|-------|-----|
| `ProfileCreate($userID, &$token, &$secret)` | `$profile = FatSecret::profileCreate($userID)->profile;` then `$profile->auth_token`, `$profile->auth_secret` |
| `ProfileGetAuth($userID, &$token, &$secret)` | `$profile = FatSecret::profileGetAuth($userID)->profile;` |
| `ProfileRequestScriptSessionKey(..., &$sessionKey)` | `FatSecret::profileRequestScriptSessionKey(...)->session_key` |
| `GetKey()`, `SetKey()`, `GetSecret()`, `SetSecret()` | Removed. Use the configuration. |
| `searchIngredients()` and `getIngredient()` | Same names and arguments. They return an **object**, not an array: change `$result['foods']` to `$result->foods`. |
| `catch (\ErrorException $e)` for API errors | `catch (\Braunson\FatSecret\FatSecretException $e)` |

**Important:** PHP method names are not case-sensitive, so `FatSecret::ProfileCreate($id, $token, $secret)` still
runs without an error. But the extra arguments are ignored and `$token` and `$secret` stay empty. Search your code
for these calls.

These names of 5.0.x continue to work:

- The provider class `Braunson\FatSecret\FatSecretServiceProvider` (deprecated).
- The facade class `Braunson\FatSecret\Facade` (deprecated).
- Credentials in `config/services.php` (`services.fatsecret.key` and `services.fatsecret.secret`). They are used
  if `FATSECRET_KEY` and `FATSECRET_SECRET` are not set.

### 6. New and optional

- OAuth 2.0: see [docs/configuration.md](docs/configuration.md).
- `FatSecret::call()` for every API method, and `FatSecret::withProfile()` for profile calls.
- `searchFoods()`, `getFood()`, `autocompleteFoods()`, `findFoodByBarcode()`, `searchRecipes()`, `getRecipe()` and
  `dateInt()`. `getFood()` uses the current version of `food.get`. FatSecret marks version 1, which
  `getIngredient()` uses, as deprecated.
- The default branch of the repository is now `main` (it was `master`). If you install `dev-master`, change it to
  `dev-main` or, better, to `^6.0`.
