<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * A floor under the response time of the panel recovery CONTROLLERS (send-recovery-code, verify-recovery-code).
 *
 * Imitating the work of the "real" branch does not make the branches equal: a fraction of a millisecond still tells a known
 * e-mail from an unknown one. Instead every answer the controller gives - sent, suppressed, refused, failed, even an exception -
 * is held until FLOOR_MILLISECONDS have passed since the controller began.
 *
 * It sits AFTER ThrottlePortalRecovery on the route, so it wraps the controller only. A 429 depends on what the caller sent (how
 * many requests), never on whether the account exists, so it leaks nothing and is not padded: padding it would let a cheap flood of
 * rejected requests keep every worker asleep.
 *
 * The wait: under Octane/Swoole (config/octane.php has enable_coroutine true, pinned by OctaneConfigIsWhatShipsTest) the request runs in a coroutine and the wait yields
 * (Swoole\Coroutine::sleep), so the worker serves other requests meanwhile; outside a coroutine (php-fpm, artisan, the tests) it is
 * a plain usleep.
 */
class FixedRecoveryResponseTime
{
    public const FLOOR_MILLISECONDS = 150;

    public function handle(Request $request, Closure $next)
    {
        $began = microtime(true);

        try {
            return $next($request);
        } finally {
            $remaining = self::FLOOR_MILLISECONDS / 1000 - (microtime(true) - $began);
            if ($remaining > 0) {
                self::wait($remaining);
            }
        }
    }

    private static function wait(float $seconds): void
    {
        if (class_exists(\Swoole\Coroutine::class) && \Swoole\Coroutine::getCid() > 0) {
            \Swoole\Coroutine::sleep($seconds);

            return;
        }

        usleep((int) ($seconds * 1_000_000));
    }
}
