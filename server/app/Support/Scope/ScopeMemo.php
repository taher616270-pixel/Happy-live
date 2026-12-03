<?php

declare(strict_types=1);

namespace App\Support\Scope;

/**
 * Answers remembered while ONE piece of work runs (a dashboard bundle answering thirteen endpoints), nothing the rest of the time.
 *
 * It is NOT a cache: it exists only between remember()'s first line and its finally, so nothing about an account survives a request
 * (Octane keeps the process, not the answers) and a second request - or the next test - always asks again. The base wraps a bundle
 * in remember(); whoever answers the scope questions (a feature with areas) stores its answers here with get(), so the base
 * never has to name that feature to turn the memo on.
 */
final class ScopeMemo
{
    /** @var array<string, mixed>|null */
    private static ?array $memo = null;

    /** Run $work with the memo on; it is gone when $work returns or throws. A nested call joins the outer one. */
    public static function remember(callable $work)
    {
        $outer = self::$memo;
        self::$memo ??= [];

        try {
            return $work();
        } finally {
            self::$memo = $outer;
        }
    }

    /** The remembered answer for $key, made once per remember(); outside remember() every call makes it again. */
    public static function get(string $key, callable $make)
    {
        if (self::$memo === null) {
            return $make();
        }

        return array_key_exists($key, self::$memo) ? self::$memo[$key] : (self::$memo[$key] = $make());
    }

    public static function active(): bool
    {
        return self::$memo !== null;
    }
}
