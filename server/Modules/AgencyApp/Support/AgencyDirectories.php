<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Support;

use Modules\AgencyApp\Contracts\AgencyDirectory;

/**
 * Where the agencies feature puts its AgencyDirectory, and where the base asks for it (a static slot like SuperPackageDedicateButton: no
 * binding in a base provider).
 *
 *   AgencyDirectories::register('agencies', new EloquentAgencyDirectory());   // from the agencies provider's boot()
 *
 * One owner at a time: a second owner is a LogicException at boot; the same owner again (a provider booting twice in one process)
 * replaces quietly. With nobody registered, current() throws (every consumer requires this feature, or asks it through FeatureCalls).
 */
final class AgencyDirectories
{
    /** @var array{owner:string,directory:AgencyDirectory}|null */
    private static ?array $slot = null;

    public static function register(string $owner, AgencyDirectory $directory): void
    {
        if (self::$slot !== null && self::$slot['owner'] !== $owner) {
            throw new \LogicException("the agency directory is already registered by '" . self::$slot['owner'] . "' (second registration by '{$owner}')");
        }
        self::$slot = ['owner' => $owner, 'directory' => $directory];
    }

    public static function current(): AgencyDirectory
    {
        return self::$slot['directory'] ?? throw new \LogicException('no agency directory registered: the agencies feature is not installed');
    }

    /** for tests only */
    public static function flush(): void
    {
        self::$slot = null;
    }
}
