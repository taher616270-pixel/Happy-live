<?php

namespace Modules\AdminPositions\Support\Area;

/**
 * Base bridge, not the AdminPositions feature: that package is not in the
 * owner's files, but the signed AgencyApp module registers its country
 * figures here unguarded on boot, so without this registry the whole
 * server fails to boot. It only holds the registrations; with no
 * AdminPositions pages installed nothing draws them. When the real
 * AdminPositions package is installed it replaces this file.
 */
final class AreaFigures
{
    /** @var array<string, callable> */
    private static array $sources = [];

    public static function register(string $name, callable $source): void
    {
        self::$sources[$name] = $source;
    }

    public static function has(string $name): bool
    {
        return isset(self::$sources[$name]);
    }

    public static function flush(): void
    {
        self::$sources = [];
    }
}
