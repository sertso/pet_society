<?php

namespace App\Support\Auth;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Verifies Google ID tokens locally against Google's published signing keys. */
class GoogleJwksVerifier implements GoogleTokenVerifier
{
    private const ISSUERS = ['accounts.google.com', 'https://accounts.google.com'];

    private const CACHE_KEY = 'google_jwks';

    public function verify(string $idToken): ?string
    {
        $audiences = config('services.google.client_ids');
        if (! $audiences) {
            return null; // sign-in not configured
        }
        $kid = $this->kid($idToken);
        if ($kid === null) {
            return null;
        }
        $keys = $this->keys($kid);
        if ($keys === null) {
            return null;
        }
        $leeway = JWT::$leeway;
        try {
            JWT::$leeway = 60;
            $claims = JWT::decode($idToken, JWK::parseKeySet($keys));
        } catch (Throwable $e) {
            Log::debug('google id token rejected', ['reason' => $e::class]);

            return null;
        } finally {
            JWT::$leeway = $leeway;
        }
        if (! isset($claims->exp) || ! in_array($claims->iss ?? null, self::ISSUERS, true) || ! in_array($claims->aud ?? null, $audiences, true)) {
            return null;
        }
        $sub = (string) ($claims->sub ?? '');

        return $sub !== '' && strlen($sub) <= 255 ? $sub : null;
    }

    private function kid(string $idToken): ?string
    {
        $parts = explode('.', $idToken);
        if (count($parts) !== 3) {
            return null;
        }
        $header = json_decode(JWT::urlsafeB64Decode($parts[0]), true);

        return is_array($header) && is_string($header['kid'] ?? null) ? $header['kid'] : null;
    }

    /** Google's JWKS, cached; refetched once (rate-limited) when the token names an unknown key. */
    private function keys(string $kid): ?array
    {
        $cached = Cache::get(self::CACHE_KEY);
        if (is_array($cached) && $this->hasKid($cached, $kid)) {
            return $cached;
        }
        if (is_array($cached) && ! Cache::add('google_jwks_refetch', 1, 60)) {
            return null; // unknown kid and we refetched less than a minute ago
        }
        try {
            $res = Http::timeout(5)->get(config('services.google.certs_url'))->throw();
        } catch (Throwable) {
            return null;
        }
        $keys = $res->json();
        if (! is_array($keys['keys'] ?? null) || $keys['keys'] === []) {
            return null;
        }
        preg_match('/max-age=(\d+)/', (string) $res->header('Cache-Control'), $m);
        Cache::put(self::CACHE_KEY, $keys, min(max((int) ($m[1] ?? 3600), 60), 86400));

        return $this->hasKid($keys, $kid) ? $keys : null;
    }

    private function hasKid(array $keys, string $kid): bool
    {
        foreach ($keys['keys'] ?? [] as $k) {
            if (($k['kid'] ?? null) === $kid) {
                return true;
            }
        }

        return false;
    }
}
