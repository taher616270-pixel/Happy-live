<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The limit on the portals' password-recovery endpoints (POST send-recovery-code and verify-recovery-code).
 *
 * Unlike a login there is no "success" to give back, so every request is an attempt. Per endpoint (same e-mail spelling folding as
 * ThrottleFailedPortalLogins):
 *  - 5 a minute for one e-mail from one address: what one stranger can spend of an account's allowance;
 *  - 60 a minute for one e-mail from every address together: a high ceiling, so that filling it takes a crowd, not a few
 *    addresses (an alert is logged at 20, it refuses nothing);
 *  - 20 a minute for one address (a list of e-mails cannot be walked).
 * These stand next to the code's own brakes (5 wrong guesses burn it, 10 sends a day, 2 minutes between sends).
 * A request over the limit is counted nowhere, so a victim's bucket cannot be kept full by hammering it.
 */
class ThrottlePortalRecovery
{
    private const PER_ACCOUNT_AND_ADDRESS = 5;
    private const PER_ACCOUNT = 60;
    private const ALERT_PER_ACCOUNT = 20;
    private const PER_ADDRESS = 20;
    private const WINDOW_SECONDS = 60;

    public function handle(Request $request, Closure $next)
    {
        $email = ThrottleFailedPortalLogins::emailKey($request->input('email'));
        $path = strtolower(trim(preg_replace('#/+#', '/', $request->decodedPath()), '/'));
        $endpoint = basename($path);

        $buckets = [
            'portal-recovery|' . $request->ip() . '|' . $path . '|' . $email => self::PER_ACCOUNT_AND_ADDRESS,
            'portal-recovery-user|' . $endpoint . '|' . $email => self::PER_ACCOUNT,
            'portal-recovery-ip|' . $endpoint . '|' . $request->ip() => self::PER_ADDRESS,
        ];

        foreach ($buckets as $key => $max) {
            if (RateLimiter::attempts($key) >= $max) {
                throw $this->refused($key, $max);
            }
        }

        $over = null;
        foreach ($buckets as $key => $max) {
            if (RateLimiter::hit($key, self::WINDOW_SECONDS) > $max && $over === null) {
                $over = [$key, $max];
            }
        }
        if ($over === null && RateLimiter::attempts('portal-recovery-user|' . $endpoint . '|' . $email) === self::ALERT_PER_ACCOUNT) {
            \Illuminate\Support\Facades\Log::error('recovery endpoint: many requests for one e-mail from several addresses', ['endpoint' => $endpoint]);
        }

        if ($over !== null) {
            foreach (array_keys($buckets) as $key) {
                \Illuminate\Support\Facades\Cache::decrement(RateLimiter::cleanRateLimiterKey($key));
            }

            throw $this->refused($over[0], $over[1]);
        }

        return $next($request);
    }

    private function refused(string $key, int $max): ThrottleRequestsException
    {
        return new ThrottleRequestsException('Too Many Attempts.', null, [
            'Retry-After' => RateLimiter::availableIn($key),
            'X-RateLimit-Limit' => $max,
            'X-RateLimit-Remaining' => 0,
        ]);
    }
}
