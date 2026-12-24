<?php

return [

    /*
    |--------------------------------------------------------------------------
    | OAuth 1.0 credentials
    |--------------------------------------------------------------------------
    |
    | The consumer key and the consumer secret (shared secret) from
    | https://platform.fatsecret.com. The profile methods and all calls made
    | for a profile always use OAuth 1.0.
    |
    */

    'key' => env('FATSECRET_KEY'),
    'secret' => env('FATSECRET_SECRET'),

    /*
    |--------------------------------------------------------------------------
    | Authentication mode
    |--------------------------------------------------------------------------
    |
    | "oauth1" signs each request with the consumer secret (HMAC-SHA1).
    | "oauth2" gets a bearer token with the client credentials grant.
    |
    */

    'auth' => env('FATSECRET_AUTH', 'oauth1'),

    /*
    |--------------------------------------------------------------------------
    | OAuth 2.0 credentials
    |--------------------------------------------------------------------------
    |
    | FatSecret gives out tokens only to the IP addresses that you registered
    | for your application. "scope" is a list of scopes divided by spaces.
    | "cache_store" is the cache store for the token (null = default store).
    |
    */

    'oauth2' => [
        'client_id' => env('FATSECRET_CLIENT_ID', env('FATSECRET_KEY')),
        'client_secret' => env('FATSECRET_CLIENT_SECRET'),
        'scope' => env('FATSECRET_SCOPE', 'basic'),
        'token_url' => env('FATSECRET_TOKEN_URL', 'https://oauth.fatsecret.com/connect/token'),
        'cache_store' => env('FATSECRET_CACHE_STORE'),
    ],

    /*
    |--------------------------------------------------------------------------
    | HTTP
    |--------------------------------------------------------------------------
    |
    | The URLs must use HTTPS. The timeouts are in seconds.
    |
    */

    'base_url' => env('FATSECRET_BASE_URL', 'https://platform.fatsecret.com/rest/server.api'),
    'timeout' => (int) env('FATSECRET_TIMEOUT') ?: 10,
    'connect_timeout' => (int) env('FATSECRET_CONNECT_TIMEOUT') ?: 5,

];
