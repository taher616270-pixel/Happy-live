<?php

declare(strict_types=1);

namespace App\Admin\Support;

/**
 * The parts features add to the panel-account screen (see AdminAccountPart). A part is registered once per owner: the same owner
 * again (a provider booting twice in one process) replaces its part, another owner is a separate part.
 */
final class AdminAccountParts
{
    /** @var array<string,AdminAccountPart> */
    private static array $parts = [];

    public static function register(string $owner, AdminAccountPart $part): void
    {
        self::$parts[$owner] = $part;
    }

    /** @return list<AdminAccountPart> */
    public static function all(): array
    {
        return array_values(array_filter(self::$parts, fn ($part, $owner) => \App\Support\FeatureSwitch::ownerOn((string) $owner), ARRAY_FILTER_USE_BOTH));
    }

    /** tests only */
    public static function flush(): void
    {
        self::$parts = [];
    }
}
