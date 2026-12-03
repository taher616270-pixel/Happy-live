<?php

declare(strict_types=1);

namespace App\Support;

use Closure;

/**
 * The webview pages a FEATURE opens in the app, for appgo:smoke-webviews: a feature tells here where its pages are (the paths, or full URLs
 * of this install) from its provider, so the command names no feature and a base without it probes nothing of it.
 *
 *   SmokeProbes::register('owner', fn (): array => DB::table->pluck('url')->all());
 */
final class SmokeProbes
{
    /** @var array<string, Closure(): array<int, string|null>> */
    private static array $probes = [];

    /** @param Closure(): array<int, string|null> $targets */
    public static function register(string $owner, Closure $targets): void
    {
        self::$probes[$owner] = $targets;
    }

    /** @return array<int, string|null> */
    public static function targets(): array
    {
        $out = [];
        foreach (self::$probes as $targets) {
            $out = array_merge($out, $targets());
        }

        return $out;
    }

    public static function flush(): void
    {
        self::$probes = [];
    }
}
