<?php

declare(strict_types=1);

namespace App\Support;

use Closure;

/**
 * How a feature changes the bottom-bar icons the colors endpoint answers: after the base resolved every slot from its own settings, each
 * registered rule may rewrite the list (the shell can show one slot as the feature's tab while the feature is on). A rule also names the
 * part of the cache key it depends on, so a toggle that does not bump the theme version still swaps the cached answer. No rule registered:
 * the base answer, one cache key per theme version. The same owner again replaces quietly.
 */
final class NavIconRules
{
    /** @var array<string, array{tweak: Closure(array<int,array<string,string>>): array<int,array<string,string>>, key: Closure(): string}> */
    private static array $rules = [];

    /**
     * @param Closure(array<int,array<string,string>>): array<int,array<string,string>> $tweak the resolved icons in, the icons out
     * @param Closure(): string $key what the rule's answer depends on, as a short string
     */
    public static function register(string $owner, Closure $tweak, Closure $key): void
    {
        self::$rules[$owner] = ['tweak' => $tweak, 'key' => $key];
    }

    /** @param array<int,array<string,string>> $icons @return array<int,array<string,string>> */
    public static function apply(array $icons): array
    {
        foreach (self::$rules as $rule) {
            $icons = ($rule['tweak'])($icons);
        }

        return $icons;
    }

    public static function cacheKeyPart(): string
    {
        $part = '';
        foreach (self::$rules as $owner => $rule) {
            $part .= '_' . $owner . ($rule['key'])();
        }

        return $part;
    }

    /** tests only */
    public static function flush(): void
    {
        self::$rules = [];
    }
}
