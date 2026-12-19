<?php

namespace App\Support\Ads;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Verifies AdMob rewarded-ad server-side verification (SSV) callbacks.
 * The signed message is the raw query string up to "&signature="; the signature is a
 * URL-safe base64 DER ECDSA (P-256, SHA-256) made with one of Google's published keys.
 */
class AdMobSsv
{
    private const CACHE_KEY = 'admob_ssv_keys';

    /** @return array<string, string>|null the callback's parameters when the signature is valid */
    public function verify(string $rawQuery): ?array
    {
        $cut = strpos($rawQuery, '&signature=');
        if ($cut === false) {
            return null;
        }
        $message = substr($rawQuery, 0, $cut);
        parse_str(substr($rawQuery, $cut + 1), $tail);
        $signature = is_string($tail['signature'] ?? null) ? $tail['signature'] : '';
        $keyId = is_string($tail['key_id'] ?? null) ? $tail['key_id'] : '';
        if ($signature === '' || $keyId === '' || ! ctype_digit($keyId)) {
            return null;
        }
        $pem = $this->key($keyId);
        if ($pem === null) {
            return null;
        }
        $der = base64_decode(strtr($signature, '-_', '+/').str_repeat('=', (4 - strlen($signature) % 4) % 4), true);
        if ($der === false || openssl_verify($message, $der, $pem, OPENSSL_ALGO_SHA256) !== 1) {
            return null;
        }
        parse_str($message, $params);

        return array_filter($params, 'is_string');
    }

    /** Google's verifier keys by id, cached for a day; refetched (rate-limited) for an unknown id. */
    private function key(string $keyId): ?string
    {
        $keys = Cache::get(self::CACHE_KEY);
        // At most one fetch a minute, also while the cache is empty (failed fetch, unsigned spam).
        if ((! is_array($keys) || ! isset($keys[$keyId])) && Cache::add('admob_ssv_refetch', 1, 60)) {
            $keys = $this->fetch() ?? (is_array($keys) ? $keys : null);
        }

        return is_array($keys) ? ($keys[$keyId] ?? null) : null;
    }

    /** @return array<string, string>|null */
    private function fetch(): ?array
    {
        try {
            $res = Http::timeout(5)->get(config('porchlings.ads.verifier_keys_url'));
            $keys = [];
            foreach ($res->json('keys') ?? [] as $k) {
                if (isset($k['keyId'], $k['pem']) && is_string($k['pem'])) {
                    $keys[(string) $k['keyId']] = $k['pem'];
                }
            }
        } catch (Throwable $e) {
            Log::warning('admob ssv keys fetch failed', ['reason' => $e::class]);

            return null;
        }
        if ($keys === []) {
            return null;
        }
        Cache::put(self::CACHE_KEY, $keys, now()->addDay());

        return $keys;
    }
}
