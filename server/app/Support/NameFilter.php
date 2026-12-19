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
        if (class_exists(\Normalizer::class)) {
            $name = \Normalizer::normalize($name, \Normalizer::FORM_KC) ?: '';
        }
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
        $len = mb_strlen($name);
        if ($len < (int) config('porchlings.names.min') || $len > (int) config('porchlings.names.max')) {
            return null;
        }
        // Latin letters only (English-first): blocks Cyrillic/Greek lookalikes of blocked words.
        if (! preg_match("/^[\p{Latin}0-9][\p{Latin}0-9 '\-]*$/u", $name)) {
            return null;
        }
        $norm = strtr(mb_strtolower($name), self::LEET);
        if (class_exists(\Normalizer::class)) { // strip accents: "fück" -> "fuck"
            $norm = preg_replace('/\p{Mn}+/u', '', \Normalizer::normalize($norm, \Normalizer::FORM_D) ?: $norm) ?? $norm;
        }
        // Two spellings: long runs cut to two letters ("fuuuck" -> "fuuck"), and every run cut to one ("fuck").
        $variants = [
            preg_replace('/(\p{L})\1{2,}/u', '$1$1', $norm) ?? $norm,
            preg_replace('/(\p{L})\1+/u', '$1', $norm) ?? $norm,
        ];
        foreach ($this->words() as $word) {
            $anywhere = str_starts_with($word, '~');
            $word = ltrim($word, '~');
            // Words with a double letter (ass, boob) are only matched in the first spelling,
            // so "Bob" is not read as "boob".
            $check = preg_match('/(\p{L})\1/u', $word) ? [$variants[0]] : $variants;
            foreach ($check as $v) {
                $flat = preg_replace('/[^\p{L}]/u', '', $v) ?? '';
                $tokens = preg_split('/[^\p{L}]+/u', $v, -1, PREG_SPLIT_NO_EMPTY) ?: [];
                if ($anywhere ? str_contains($flat, $word) : (in_array($word, $tokens, true) || $flat === $word)) {
                    return null;
                }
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
