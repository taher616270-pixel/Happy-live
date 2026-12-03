<?php

declare(strict_types=1);

namespace App\Admin\Support;

/**
 * The notification lists the unified screen can serve. 'admin' is the base's own; a feature that has a portal with its own notifications
 * registers it from its provider's boot() (the screen never names that feature):
 *
 *   NotificationPortals::register('portal_key', 'owner', new OwnNotificationPortal());
 *
 * One owner per portal key: another owner taking a key is a LogicException at boot; the same owner again (a provider booting twice in one
 * process) replaces quietly. A portal key nobody registered fails loudly on first use, like the class that forgot to set it always did.
 */
final class NotificationPortals
{
    /** @var array<string,array{owner:string,portal:NotificationPortal}> */
    private static array $portals = [];

    public static function register(string $key, string $owner, NotificationPortal $portal): void
    {
        if (! preg_match('/^[a-z][a-z0-9_]*$/D', $key) || $key === 'admin') {
            throw new \InvalidArgumentException("not a notification portal key: {$key}");
        }
        if (isset(self::$portals[$key]) && self::$portals[$key]['owner'] !== $owner) {
            throw new \LogicException("notification portal '{$key}' is already registered by '" . self::$portals[$key]['owner'] . "' (second registration by '{$owner}')");
        }
        self::$portals[$key] = ['owner' => $owner, 'portal' => $portal];
    }

    public static function for(string $key): NotificationPortal
    {
        if ($key === 'admin') {
            return new AdminNotificationPortal();
        }

        return self::$portals[$key]['portal'] ?? throw new \LogicException("no notification portal '{$key}' is registered");
    }

    /** who registered what: for the boot report and the tests */
    public static function registered(): array
    {
        return array_map(fn ($p) => $p['owner'], self::$portals);
    }

    /** tests only */
    public static function flush(): void
    {
        self::$portals = [];
    }
}
