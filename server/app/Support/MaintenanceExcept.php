<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The server-to-server URIs a FEATURE keeps reachable while the deploy has the site in maintenance mode (a third-party service that
 * gets a 503 may give up, or retry on a schedule we do not control). A feature's provider adds its own callback:
 *
 *   MaintenanceExcept::add;
 *
 * PreventRequestsDuringMaintenance reads this list next to its own. A feature that is not installed adds nothing, so its URI is
 * not exempt (it has no route either). PROTECTED DATA: only a callback that authenticates itself (a signature or a shared secret) and whose
 * retry is harmless may be listed; tests/Feature/Routes/MaintenanceExceptListTest.php pins the whole list, base and features.
 */
final class MaintenanceExcept
{
    /** @var list<string> */
    private static array $uris = [];

    public static function add(string $uri): void
    {
        $uri = trim($uri, '/');
        if ($uri === '' || str_contains($uri, '*')) {
            throw new \InvalidArgumentException('a maintenance exemption is one exact URI, never a wildcard');
        }
        if (! in_array($uri, self::$uris, true)) {
            self::$uris[] = $uri;
        }
    }

    /** @return list<string> */
    public static function all(): array
    {
        return self::$uris;
    }
}
