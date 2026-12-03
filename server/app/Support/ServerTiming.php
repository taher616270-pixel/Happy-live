<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/**
 * Server-Timing for the panel and the API: how long the APP spent on a request, split into the part the database took and
 * the part the views took, so the server's share is measured without the network (TTFB minus RTT was the only way before).
 *
 *   Server-Timing: app;dur=41.2, db;dur=6.8;desc="5 queries", view;dur=12.3;desc="26 views"
 *
 * Off unless SERVER_TIMING is true (config app.server_timing): a response header with timings is useful for the team and
 * for the support of a customer, and is not something every install should publish. The collector is static on purpose:
 * the listeners are registered once per process (Octane keeps the process, and a listener added per request would pile up)
 * and the numbers belong to the request in flight, which `begin()` resets.
 */
final class ServerTiming
{
    private static bool $listening = false;

    private static float $start = 0.0;

    private static float $dbMs = 0.0;

    private static int $queries = 0;

    private static ?float $firstView = null;

    private static int $views = 0;

    public static function enabled(): bool
    {
        return (bool) config('app.server_timing', false);
    }

    /** once per process; harmless to call again */
    public static function listen(): void
    {
        if (self::$listening || ! self::enabled()) {
            return;
        }
        self::$listening = true;

        DB::listen(static function ($query): void {
            self::$dbMs += (float) $query->time;
            self::$queries++;
        });
        Event::listen('composing:*', static function (): void {
            self::$firstView ??= microtime(true);
            self::$views++;
        });
    }

    public static function begin(): void
    {
        self::$start = microtime(true);
        self::$dbMs = 0.0;
        self::$queries = 0;
        self::$firstView = null;
        self::$views = 0;
    }

    public static function header(): string
    {
        $now = microtime(true);
        $parts = [sprintf('app;dur=%.1f', ($now - self::$start) * 1000)];
        $parts[] = sprintf('db;dur=%.1f;desc="%d queries"', self::$dbMs, self::$queries);
        if (self::$firstView !== null) {
            $parts[] = sprintf('view;dur=%.1f;desc="%d views"', ($now - self::$firstView) * 1000, self::$views);
        }

        return implode(', ', $parts);
    }
}
