# Security policy

## Supported versions

| Version | Supported |
|---------|-----------|
| 6.x     | Yes       |
| 5.x and earlier | No |

## Report a vulnerability

Do not open a public issue for a security problem.

Use GitHub private vulnerability reporting:
<https://github.com/Braunson/fatsecret-laravel/security/advisories/new>

Include the package version, a description of the problem and, if possible, steps to reproduce it. You will get a
reply as soon as possible.

## Security notes for users

- Keep `FATSECRET_SECRET` and `FATSECRET_CLIENT_SECRET` in `.env` or a secret store. Do not commit them.
- A profile `auth_token` and `auth_secret` give access to the data of one user. Encrypt them when you store them
  (for example with the `encrypted` Eloquent cast) and do not send them to the browser.
- In OAuth 2.0 mode the access token is kept in your Laravel cache. Use a cache store that only your application
  can read.
- Tools that record HTTP client traffic (for example Laravel Telescope) can record request bodies and responses.
  These contain profile tokens, signatures and access tokens. Filter them or do not use such tools in production.
- The package marks its secret parameters as sensitive. A call through the facade goes through a Laravel method
  that the package cannot mark, so a stack trace with arguments can show a profile token and secret. Keep
  `zend.exception_ignore_args=On` in production (the default of `php.ini-production`).
- The package objects keep their secrets in `SensitiveParameterValue` objects and cannot be serialized. But the
  client has a reference to the Laravel HTTP client, and through it to the application container and its
  configuration. A dump of the client in a Laravel application (`dd()`, `print_r()`) can thus show the
  configuration, with the secrets. Do not dump the client in production. Do not put the client in a queued
  job. Resolve it in the job.
- The message of an `ApiException` comes from FatSecret. Do not show it to end users without a check.
- The API response is data from a remote system. Escape it before you put it in HTML.
