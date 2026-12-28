<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * The limit on POST each role portal's login: it counts FAILED logins only.
 *
 * First put throttle:portal-login here, which counts every request: a branch office behind one
 * NAT address, all signing in at shift start, ran into the per-address cap with nobody having
 * mistyped anything. Now a successful login costs nothing, and
 *
 *  - 5 failures a minute for one e-mail from one address (per panel) stop a password being guessed;
 *  - 20 failures a minute for one e-mail from ANY address stop it being guessed from many (a botnet, or one
 *    client that rotates the address the app sees);
 *  - 20 failures a minute for one address stop a list of e-mails being walked.
 *
 * The attempt is counted BEFORE the password is looked at and given back when the login succeeds. Counting
 * afterwards let a burst of parallel guesses all pass the check before the first one was recorded.
 *
 * A login is a success when it signs somebody in AND starts a new session (SessionGuard::login migrates it):
 * posting a wrong password while already holding a session does not count as one. The e-mail in the key is
 * normalised (see emailKey) so spelling it differently does not open a second bucket.
 */
class ThrottleFailedPortalLogins
{
    private const PER_ACCOUNT_AND_ADDRESS = 5;
    private const PER_ACCOUNT = 20;
    private const PER_ADDRESS = 20;
    private const WINDOW_SECONDS = 60;

    public function handle(Request $request, Closure $next)
    {
        // every panel's sign-in posts `email`: it is the account of the buckets
        $email = self::emailKey($request->input('email'));

        // key => ceiling, and whether a success gives it back
        // decodedPath(): /tenant/logi%6e routes to the login action too; a raw path would give each spelling its own bucket
        $path = strtolower(trim(preg_replace('#/+#', '/', $request->decodedPath()), '/'));

        $buckets = [
            'portal-login|' . $request->ip() . '|' . $path . '|' . $email => self::PER_ACCOUNT_AND_ADDRESS,
            'portal-login-user|' . $email => self::PER_ACCOUNT,
            'portal-login-ip|' . $request->ip() => self::PER_ADDRESS,
        ];

        // A request the limit refuses is NOT an attempt: it is looked at first and counted nowhere. Counting refused
        // requests as well let anyone who knows an e-mail keep its bucket full for ever (20 requests a minute) and so lock
        // the real owner out of every address; refused ones now leave the buckets exactly where they were.
        foreach ($buckets as $key => $max) {
            if (RateLimiter::attempts($key) >= $max) {
                throw new ThrottleRequestsException('Too Many Attempts.', null, [
                    'Retry-After' => RateLimiter::availableIn($key),
                    'X-RateLimit-Limit' => $max,
                    'X-RateLimit-Remaining' => 0,
                ]);
            }
        }

        // counted before the password is looked at; the hit's own result decides a race the check above could not see
        $over = null;
        foreach ($buckets as $key => $max) {
            if (RateLimiter::hit($key, self::WINDOW_SECONDS) > $max && $over === null) {
                $over = [$key, $max];
            }
        }

        if ($over !== null) {
            foreach (array_keys($buckets) as $key) {
                Cache::decrement(RateLimiter::cleanRateLimiterKey($key));
            }

            throw new ThrottleRequestsException('Too Many Attempts.', null, [
                'Retry-After' => RateLimiter::availableIn($over[0]),
                'X-RateLimit-Limit' => $over[1],
                'X-RateLimit-Remaining' => 0,
            ]);
        }

        $sessionBefore = $request->hasSession() ? $request->session()->getId() : null;

        $response = $next($request);
        AdminPageProbe::mark('login_throttle_after');

        $signedIn = Auth::guard('admin')->check()
            && $request->hasSession()
            && $request->session()->getId() !== $sessionBefore;

        if ($signedIn) {
            // a success is not an attempt against anything: give it back, and wipe the account's own counts
            foreach (array_keys($buckets) as $key) {
                if (str_starts_with($key, 'portal-login-ip|')) {
                    Cache::decrement(RateLimiter::cleanRateLimiterKey($key));
                } else {
                    RateLimiter::clear($key);
                }
            }
        }

        AdminPageProbe::mark('login_throttle_cleared');

        return $response;
    }

    /**
     * One key for every spelling the login would treat as the same account (or that no account has):
     * invalid UTF-8 scrubbed, control, format and zero-width characters and every kind of space
     * removed (bob\0, b<ZWSP>ob, "bob "), full-width forms and accents folded to plain ASCII letters (ｂｏｂ, bób), lower case.
     */
    public static function emailKey($value): string
    {
        // mb_scrub turns an invalid byte into '?': drop those too, they would only split a bucket
        $value = is_string($value) ? str_replace('?', '', mb_scrub($value)) : '';

        // compatibility forms (full-width letters, ligatures) to their plain letters
        if (class_exists(\Normalizer::class)) {
            $value = \Normalizer::normalize($value, \Normalizer::FORM_KC) ?: $value;
        }

        $value = preg_replace('/[\p{C}\p{Z}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2064}\x{FEFF}]+/u', '', $value) ?? '';

        return Str::lower(Str::ascii($value));
    }
}
