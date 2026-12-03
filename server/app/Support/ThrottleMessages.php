<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The wording of a 429 answer. The base says the neutral sentence; a feature whose routes have their own wording registers it for the
 * path it lives under (a translation key, shown with __()).
 */
final class ThrottleMessages
{
    /** @var array<string,string> path fragment => translation key */
    private static array $byPath = [];

    public static function register(string $pathFragment, string $translationKey): void
    {
        self::$byPath[$pathFragment] = $translationKey;
    }

    public static function forPath(string $path): string
    {
        foreach (self::$byPath as $fragment => $key) {
            if (str_contains($path, $fragment)) {
                return (string) __($key);
            }
        }

        return (string) __('api_responses.too_many_requests_generic');
    }

    /** tests only */
    public static function flush(): void
    {
        self::$byPath = [];
    }
}
