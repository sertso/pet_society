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

    public function verify(string $idToken): ?string
    {
        $audiences = config('services.google.client_ids');
        if (! $audiences) {
            return null; // sign-in not configured
        }
        try {
            JWT::$leeway = 60;
            $claims = JWT::decode($idToken, JWK::parseKeySet($this->keys()));
        } catch (Throwable $e) {
            Log::info('google id token rejected', ['reason' => $e->getMessage()]);

            return null;
        }
        if (! in_array($claims->iss ?? null, self::ISSUERS, true) || ! in_array($claims->aud ?? null, $audiences, true)) {
            return null;
        }
        $sub = (string) ($claims->sub ?? '');

        return $sub !== '' && strlen($sub) <= 64 ? $sub : null;
    }

    /** Google's JWKS, cached for as long as Google says (default one hour). */
    private function keys(): array
    {
        $cached = Cache::get('google_jwks');
        if (is_array($cached)) {
            return $cached;
        }
        $res = Http::timeout(5)->get(config('services.google.certs_url'))->throw();
        preg_match('/max-age=(\d+)/', (string) $res->header('Cache-Control'), $m);
        $keys = $res->json();
        Cache::put('google_jwks', $keys, (int) ($m[1] ?? 3600));

        return $keys;
    }
}
