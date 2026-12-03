<?php

namespace App\Support;

/**
 * Everything a search box or an action does with a typed id (the special id contract, sections 2.3 and 5).
 * The visible id can be letters now ("AAA", "VIP7"), so a typed id is normalised the way a stored special value is
 * (trim, Arabic/Persian digits to English, UPPERCASE), and `%` `_` `\` typed by the user are plain characters, never wildcards.
 */
final class IdSearch
{
    /** Below this many characters a LIKE is just noise (two letters match half the table): exact match only. */
    public const MIN_LIKE_LENGTH = 3;

    public static function normalize(mixed $key): string
    {
        // an array / object where an id belongs (a hand-built request) is no id: it matches nobody instead of throwing
        if (! is_scalar($key) && $key !== null) {
            return '';
        }
        $key = trim((string) $key);
        if ($key === '') {
            return '';
        }

        return mb_strtoupper(function_exists('convertArabicToEnglishNumbers') ? (string) convertArabicToEnglishNumbers($key) : $key);
    }

    /** The value as a LIKE operand that matches only itself. */
    public static function escapeLike(string $value): string
    {
        $bs = chr(92);

        return str_replace([$bs, '%', '_'], [$bs . $bs, $bs . '%', $bs . '_'], $value);
    }

    /** "%key%" for names and other free text: wildcards escaped, no length floor. */
    public static function containsText(mixed $key): string
    {
        return '%' . self::escapeLike(is_scalar($key) ? trim((string) $key) : '') . '%';
    }

    /** "%key%" for an id column; a key shorter than MIN_LIKE_LENGTH is the exact value (a LIKE without wildcards). */
    public static function contains(mixed $key): string
    {
        $key = self::normalize($key);

        return mb_strlen($key) >= self::MIN_LIKE_LENGTH ? '%' . self::escapeLike($key) . '%' : self::escapeLike($key);
    }

    /** "key%" for an id column, same floor as contains(). */
    public static function startsWith(mixed $key): string
    {
        $key = self::normalize($key);

        return mb_strlen($key) >= self::MIN_LIKE_LENGTH ? self::escapeLike($key) . '%' : self::escapeLike($key);
    }
}
