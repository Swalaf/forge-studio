<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Licence key prefix
    |--------------------------------------------------------------------------
    |
    | Prepended to every generated key (e.g. FORGE-7KQ2M-...). Keys carry 100
    | bits of CSPRNG entropy after the prefix, so they cannot be guessed.
    |
    */

    'key_prefix' => env('LICENSE_KEY_PREFIX', 'FORGE'),

    /*
    |--------------------------------------------------------------------------
    | Response signing (Ed25519)
    |--------------------------------------------------------------------------
    |
    | Every licence-server response is signed so installed scripts can trust a
    | cached "valid" answer while the server is unreachable (offline grace).
    | Generate a pair with `php artisan license:keygen`. The secret key stays
    | on this server; the public key is embedded in the scripts you sell.
    |
    */

    'signing_secret_key' => env('LICENSE_SIGNING_SECRET_KEY'),

    'signing_public_key' => env('LICENSE_SIGNING_PUBLIC_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Defaults for new licences
    |--------------------------------------------------------------------------
    */

    'default_grace_days' => (int) env('LICENSE_GRACE_DAYS', 7),

    'default_max_activations' => [
        'regular' => 1,
        'extended' => 5,
    ],

    /*
    | How often an installation should re-check with the server, in hours.
    */

    'check_interval_hours' => (int) env('LICENSE_CHECK_INTERVAL_HOURS', 24),

    /*
    |--------------------------------------------------------------------------
    | Development hosts
    |--------------------------------------------------------------------------
    |
    | Activations on these hosts are allowed but never consume an activation
    | slot, so buyers can run a local or staging copy alongside production.
    | Entries starting with "." match any subdomain suffix.
    |
    */

    'development_hosts' => ['localhost', '127.0.0.1', '::1', '.test', '.local', '.localhost', '.invalid'],

    /*
    |--------------------------------------------------------------------------
    | API rate limits (requests per minute)
    |--------------------------------------------------------------------------
    */

    'rate_limit_per_ip' => (int) env('LICENSE_API_RATE_PER_IP', 60),

    'rate_limit_per_key' => (int) env('LICENSE_API_RATE_PER_KEY', 20),

];
