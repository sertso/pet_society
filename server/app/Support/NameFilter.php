<?php

namespace App\Support;

/**
 * Cat names are the only player text other players may see (CLAUDE.md), so they are
 * restricted to letters, digits, spaces, apostrophes and hyphens and checked against a blocklist.
 */
class NameFilter
{
    private const LEET = ['0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't', '8' => 'b', '@' => 'a', '$' => 's', '!' => 'i'];

    /** @var list<string>|null */
    private static ?array $words = null;

    /** Returns the cleaned name, or null if it is not allowed. */
    public function clean(string $name): ?string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
        $len = mb_strlen($name);
        if ($len < (int) config('porchlings.names.min') || $len > (int) config('porchlings.names.max')) {
            return null;
        }
        if (! preg_match("/^[\p{L}\p{N}][\p{L}\p{N} '\-]*$/u", $name)) {
            return null;
        }
        $norm = strtr(mb_strtolower($name), self::LEET);
        $flat = preg_replace('/[^\p{L}]/u', '', $norm) ?? '';
        $tokens = preg_split('/[^\p{L}]+/u', $norm, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($this->words() as $word) {
            $blocked = str_starts_with($word, '~')
                ? str_contains($flat, substr($word, 1))
                : in_array($word, $tokens, true) || $flat === $word;
            if ($blocked) {
                return null;
            }
        }

        return $name;
    }

    /** @return list<string> */
    private function words(): array
    {
        return self::$words ??= array_values(array_filter(
            array_map('trim', file(resource_path('name-filter/blocked.txt')) ?: []),
            fn ($w) => $w !== '' && ! str_starts_with($w, '#'),
        ));
    }
}
