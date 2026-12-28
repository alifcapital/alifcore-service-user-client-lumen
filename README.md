User Service lumen client Package
==========

User Client for Lumen 9 (PHP >= 8.2)

Installation
============

add this lines to composer.json file:
```php
composer require alifcapital/alifcore-service-user-client-lumen   
```

add this line in Register Service Providers section (bootstrap/app.php):
```php
$app->register(AlifCapital\UserServiceClient\ServiceProvider::class);
```

add routeMiddleware (bootstrap\app.php):
```php
 $app->routeMiddleware([
     'auth' => App\Http\Middleware\Authenticate::class,
     'role' => AlifCapital\UserServiceClient\Http\Middleware\RoleMiddleware::class
 ]);
```


Configuration
============
- Run `php artisan user_client:publish-config` to publish configs (`config/user_client.php`)

add this line in Register configure section (bootstrap/app.php):
```php
$app->configure('user_client');   
```

add this line in Environments (.env):
```dotenv
USER_CLIENT_SERVICE_NAME=alif-shop-settings #(every service had unique service_name)
USER_SERVICE_BASE_URL=https://{host}/service_user #(URL of user service)
USER_CLIENT_PUBLIC_KEY_TTL=60 #cache in seconds; after it the key is re-fetched (key rotation)
USER_CLIENT_LEEWAY=0 #allowed clock skew in seconds for exp/nbf/iat
```

Optional:
```dotenv
# Pin the RSA public key (PEM, "\n" allowed for line breaks) - it will never be fetched over the network
USER_CLIENT_PUBLIC_KEY="-----BEGIN PUBLIC KEY-----\n...\n-----END PUBLIC KEY-----"
# Allow plain http:// USER_SERVICE_BASE_URL (default true; set false to require https)
USER_CLIENT_ALLOW_INSECURE_URL=true
```

Tokens must contain `exp`; `nbf`/`iat` (if present) are validated too.
If the user service is unavailable, the last known key from the DB is used.

migrate:
```php
    php artisan migrate
```
