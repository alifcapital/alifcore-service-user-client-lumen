<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Edit to set the service's name
    |--------------------------------------------------------------------------

     */
    'service_name' => env('USER_CLIENT_SERVICE_NAME'),

    /*
    |--------------------------------------------------------------------------
    | Edit to set the service's url (http:// or https://)
    |--------------------------------------------------------------------------

     */
    'user_service_url' => env('USER_SERVICE_BASE_URL'),

    /*
    |--------------------------------------------------------------------------
    | Allow plain http:// for user_service_url (default: true, set false to require https)
    |--------------------------------------------------------------------------

     */
    'allow_insecure_url' => env('USER_CLIENT_ALLOW_INSECURE_URL', true),

    /*
    |--------------------------------------------------------------------------
    | Optional pinned RSA public key (PEM). When set, the key is never
    | fetched over the network.
    |--------------------------------------------------------------------------

     */
    'public_key' => env('USER_CLIENT_PUBLIC_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Edit to set the service's Public Key cache TTL (seconds).
    | After it expires the key is fetched again from the user service,
    | so a rotated key is picked up automatically.
    |--------------------------------------------------------------------------

     */

    'public_key_ttl' => env('USER_CLIENT_PUBLIC_KEY_TTL', 200),

    /*
    |--------------------------------------------------------------------------
    | Allowed clock skew (seconds) for exp / nbf / iat validation
    |--------------------------------------------------------------------------

     */
    'leeway' => env('USER_CLIENT_LEEWAY', 0),
];
