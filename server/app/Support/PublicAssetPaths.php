<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Stored picture paths that the application itself serves from public/ instead of the media disk (a feature's bundled library, published with
 * the feature: getImagePath() answers asset($path) for them, so no deploy step has to copy them to the disk first).
 *
 *   PublicAssetPaths::register('my_feature', '~^images/flags/[A-Za-z0-9_-]+\.svg$~D');
 *
 * A path is served from public/ when ANY registered pattern matches it; a server whose feature is not installed registers nothing.
 */
final class PublicAssetPaths
{
    /** @var array<string,string> owner => pattern */
    private static array $patterns = [];

    public static function register(string $owner, string $pattern): void
    {
        self::$patterns[$owner] = $pattern;
    }

    public static function matches(string $path): bool
    {
        foreach (self::$patterns as $pattern) {
            if (preg_match($pattern, $path) === 1) {
                return true;
            }
        }

        return false;
    }

    public static function flush(): void
    {
        self::$patterns = [];
    }
}
