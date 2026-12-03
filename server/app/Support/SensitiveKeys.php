<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Request and response keys whose values the API request log masks, besides the base's own list. A feature registers the keys of
 * the secrets it takes (from its provider); a key is written the way it is sent, and compared normalised (lower case, letters and
 * digits only), on the whole key. Registered once per owner: the same owner again replaces quietly.
 */
final class SensitiveKeys
{
    /** @var array<string, list<string>> owner => normalised keys */
    private static array $keys = [];

    /** @param list<string> $keys */
    public static function register(string $owner, array $keys): void
    {
        self::$keys[$owner] = array_map(static fn (string $key): string => preg_replace('/[^a-z0-9]/', '', mb_strtolower($key)), $keys);
    }

    /** @return list<string> */
    public static function all(): array
    {
        return array_values(array_unique(array_merge([], ...array_values(self::$keys))));
    }

    /** tests only */
    public static function flush(): void
    {
        self::$keys = [];
    }
}
