<?php namespace AlifCapital\UserServiceClient;


use AlifCapital\UserServiceClient\Models\UserClientPublicKey;
use AlifCapital\UserServiceClient\Validation\Constraint\IsExpired;

use DateInterval;
use InvalidArgumentException;
use Throwable;

use GuzzleHttp\Client;
use GuzzleHttp\Utils;
use GuzzleHttp\Exception\GuzzleException;

use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Auth\AuthenticationException;

use Lcobucci\Clock\SystemClock;
use Lcobucci\JWT\Encoding\JoseEncoder;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Signer\Rsa\Sha256;
use Lcobucci\JWT\Token\Parser;
use Lcobucci\JWT\UnencryptedToken;
use Lcobucci\JWT\Validation\Constraint\LooseValidAt;
use Lcobucci\JWT\Validation\Constraint\SignedWith;
use Lcobucci\JWT\Validation\RequiredConstraintsViolated;
use Lcobucci\JWT\Validation\Validator;


class VerifyJwt
{
    private const CACHE_KEY = 'user_client_cached_public_key';
    private const FETCH_FAILED_CACHE_KEY = 'user_client_public_key_fetch_failed';
    private const FETCH_FAILED_TTL = 10;

    /**
     * Fetch the public key from the user service and remember it in the DB.
     *
     * @throws AuthenticationException
     */
    public static function getPublicKey(): string
    {
        $baseUrl = (string) config('user_client.user_service_url');
        static::assertSecureUrl($baseUrl);

        try {
            $client = new Client(['timeout' => 2, 'allow_redirects' => false]);
            $response = $client->request('POST', rtrim($baseUrl, '/') . '/auth/public_key', [
                'json' => [
                    'service_name' => config('user_client.service_name')
                ]
            ]);
            $decoded = Utils::jsonDecode((string) $response->getBody(), false);
        } catch (GuzzleException|InvalidArgumentException $e) {
            Log::error('user_client: failed to fetch public key', ['exception' => $e]);
            throw new AuthenticationException('Unauthenticated.');
        }

        $publicKey = $decoded->response->public_key ?? null;

        if ($response->getStatusCode() !== Response::HTTP_OK || ! static::isValidRsaPublicKey($publicKey)) {
            Log::error('user_client: user service returned an invalid public key', [
                'status' => $response->getStatusCode(),
            ]);
            throw new AuthenticationException('Unauthenticated.');
        }

        static::saveToDB($publicKey);

        return $publicKey;
    }

    /**
     * Returns the public key: pinned in config, or cached, or freshly fetched
     * from the user service (so rotation is picked up after the cache TTL),
     * falling back to the last known key from the DB if the service is down.
     *
     * @throws AuthenticationException
     */
    public static function cachedPublicKey(): string
    {
        $pinned = config('user_client.public_key');
        if (is_string($pinned) && $pinned !== '') {
            $pinned = str_replace('\n', "\n", $pinned);
            if (! static::isValidRsaPublicKey($pinned)) {
                Log::error('user_client: USER_CLIENT_PUBLIC_KEY is not a valid RSA public key');
                throw new AuthenticationException('Unauthenticated.');
            }
            return $pinned;
        }

        $cached = Cache::get(self::CACHE_KEY);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        try {
            if (Cache::get(self::FETCH_FAILED_CACHE_KEY)) {
                // Do not hammer the user service on every request while it is down.
                throw new AuthenticationException('Unauthenticated.');
            }
            $publicKey = static::getPublicKey();
        } catch (AuthenticationException $e) {
            Cache::put(self::FETCH_FAILED_CACHE_KEY, true, self::FETCH_FAILED_TTL);

            $publicKey = UserClientPublicKey::query()
                ->where('status', UserClientPublicKey::STATUS_ACTIVE)
                ->latest('id')
                ->value('public_key');

            if (! static::isValidRsaPublicKey($publicKey)) {
                throw $e;
            }
        }

        Cache::put(self::CACHE_KEY, $publicKey, (int) config('user_client.public_key_ttl', 200));

        return $publicKey;
    }

    /**
     * @param string $publicKey
     */
    public static function saveToDB(string $publicKey): void
    {
        $current = UserClientPublicKey::query()
            ->where('status', UserClientPublicKey::STATUS_ACTIVE)
            ->latest('id')
            ->value('public_key');

        if ($current === $publicKey) {
            return;
        }

        UserClientPublicKey::query()
            ->where('status', UserClientPublicKey::STATUS_ACTIVE)
            ->update(['status' => UserClientPublicKey::STATUS_INACTIVE]);

        $userClientPublicKey = new UserClientPublicKey();
        $userClientPublicKey->public_key = $publicKey;
        $userClientPublicKey->status = UserClientPublicKey::STATUS_ACTIVE;
        $userClientPublicKey->save();
    }


    /**
     * @param mixed $jwt
     * @return array|null null when the token is invalid
     *
     * @throws AuthenticationException when the public key is unavailable
     */
    public static function verifyToken($jwt): ?array
    {
        $serviceName = config('user_client.service_name');

        if (! is_string($jwt) || $jwt === '' || ! is_string($serviceName) || $serviceName === '') {
            return null;
        }

        // Parse first: malformed tokens must not trigger a public key fetch.
        try {
            $token = (new Parser(new JoseEncoder()))->parse($jwt);
        } catch (Throwable $e) {
            return null;
        }

        if (! $token instanceof UnencryptedToken) {
            return null;
        }

        $key = InMemory::plainText(static::cachedPublicKey());
        $clock = SystemClock::fromSystemTimezone();
        $leeway = new DateInterval('PT' . max(0, (int) config('user_client.leeway', 0)) . 'S');

        try {
            (new Validator())->assert(
                $token,
                new SignedWith(new Sha256(), $key),
                new IsExpired($clock, $leeway),
                new LooseValidAt($clock, $leeway)
            );
        } catch (RequiredConstraintsViolated $e) {
            return null;
        }

        $roles = $token->claims()->get('roles');

        if (! is_array($roles) || ! array_key_exists($serviceName, $roles) || ! is_array($roles[$serviceName])) {
            return null;
        }

        return [
            'id' => $token->claims()->get('sub'),
            'username' => $token->claims()->get('username'),
            'roles' => $roles[$serviceName]
        ];
    }

    /**
     * @throws AuthenticationException
     */
    private static function assertSecureUrl(string $url): void
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = parse_url($url, PHP_URL_HOST);
        $allowInsecure = filter_var(config('user_client.allow_insecure_url', true), FILTER_VALIDATE_BOOLEAN);

        if (! $host || ! ($scheme === 'https' || ($allowInsecure && $scheme === 'http'))) {
            Log::error('user_client: USER_SERVICE_BASE_URL must be a valid http(s):// URL');
            throw new AuthenticationException('Unauthenticated.');
        }
    }

    /**
     * @param mixed $publicKey
     */
    private static function isValidRsaPublicKey($publicKey): bool
    {
        if (! is_string($publicKey) || $publicKey === '') {
            return false;
        }

        $resource = openssl_pkey_get_public($publicKey);
        if ($resource === false) {
            return false;
        }

        $details = openssl_pkey_get_details($resource);

        return is_array($details) && $details['type'] === OPENSSL_KEYTYPE_RSA && $details['bits'] >= 2048;
    }

}
