# Configuration

Publish the file if you want to change it:

```shell
php artisan vendor:publish --tag=fatsecret-config
```

All options can be set with environment variables.

| Option | Environment variable | Default | Description |
|--------|----------------------|---------|-------------|
| `key` | `FATSECRET_KEY` | none | OAuth 1.0 consumer key |
| `secret` | `FATSECRET_SECRET` | none | OAuth 1.0 consumer secret |
| `auth` | `FATSECRET_AUTH` | `oauth1` | `oauth1` or `oauth2` |
| `oauth2.client_id` | `FATSECRET_CLIENT_ID` | value of `FATSECRET_KEY` | OAuth 2.0 client ID |
| `oauth2.client_secret` | `FATSECRET_CLIENT_SECRET` | none | OAuth 2.0 client secret |
| `oauth2.scope` | `FATSECRET_SCOPE` | `basic` | Scopes, divided by spaces |
| `oauth2.token_url` | `FATSECRET_TOKEN_URL` | `https://oauth.fatsecret.com/connect/token` | Token endpoint (HTTPS only) |
| `oauth2.cache_store` | `FATSECRET_CACHE_STORE` | default store | Cache store for the access token |
| `base_url` | `FATSECRET_BASE_URL` | `https://platform.fatsecret.com/rest/server.api` | API endpoint (HTTPS only, no query string) |
| `timeout` | `FATSECRET_TIMEOUT` | `10` | Response timeout in seconds |
| `connect_timeout` | `FATSECRET_CONNECT_TIMEOUT` | `5` | Connection timeout in seconds |

## OAuth 1.0 (default)

```dotenv
FATSECRET_KEY=your-consumer-key
FATSECRET_SECRET=your-consumer-secret
```

Each request gets a new nonce and timestamp and an HMAC-SHA1 signature. OAuth 1.0 works for all methods,
including the profile methods.

## OAuth 2.0

```dotenv
FATSECRET_AUTH=oauth2
FATSECRET_CLIENT_ID=your-client-id
FATSECRET_CLIENT_SECRET=your-client-secret
FATSECRET_SCOPE="basic premier barcode"
```

- The default scope is `basic`. For the Premier Free and Premier plans, use `basic premier barcode`: the
  **Premier or higher** methods need the `premier` scope, and `findFoodByBarcode()` also needs `barcode`.

- FatSecret documents these scopes: `basic`, `premier`, `barcode`, `localization`, `nlp`, `image-recognition`
  and `feedback`. Your account must have access to a scope before you can ask for it.
- FatSecret gives tokens only to the IP addresses that you registered for your application.
- The token is kept in the cache until 60 seconds before it expires. If FatSecret returns error 13 (invalid
  token), the package gets a new token and sends the request one more time.
- The `profile.*` methods and calls for a profile (`withProfile()`, or `call()` with a token and secret) are
  always signed with OAuth 1.0.
  They need `FATSECRET_KEY` and `FATSECRET_SECRET`.

## Configuration files from version 5

A file that you published with version 5 has only `key` and `secret`. It continues to work, because the package
adds the defaults of the other options. If the file has the placeholder values `YOUR-API-KEY` and
`YOUR-API-SECRET` and the environment variables are not set, the package throws a `ConfigurationException`.

Version 5.0 had the credentials in `config/services.php` (`services.fatsecret.key` and
`services.fatsecret.secret`). The package uses them if `FATSECRET_KEY` and `FATSECRET_SECRET` are not set.

After the update, run `php artisan config:clear` (or `config:cache` again), so that a cached configuration gets
the new options.
