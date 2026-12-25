<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class AuthRateLimiter
{
    /** failed logins of one account, from every address together, before it is refused for the rest of the hour */
    private const ACCOUNT_FAILURES_PER_HOUR = 30;

    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next, string $maxAttempts = '5', string $decayMinutes = '1'): Response
    {
        // Create unique key based on IP + endpoint + identifier (email/phone if present)
        $key = $this->resolveRequestSignature($request);

        // Check if rate limit is exceeded
        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            $seconds = RateLimiter::availableIn($key);

            // Log suspicious activity
            Log::warning('Rate limit exceeded on auth endpoint', [
                'ip' => $request->ip(),
                'endpoint' => $request->path(),
                'user_agent' => $request->userAgent(),
                'identifier_hash' => $this->loggable($this->getIdentifier($request)),
                'available_in' => $seconds . ' seconds'
            ]);

            return $this->tooMany(__('Too many attempts. Please try again in :minutes minute(s).', ['minutes' => ceil($seconds / 60)]), (int) $seconds);
        }

        // The same account is also capped across ALL addresses: a guesser with many IPs gets one bucket per IP above, so the account's own
        // failed logins are counted here whatever the address.
        $identifier = $this->getIdentifier($request);
        $accountKey = $identifier === 'anonymous' ? null : 'auth_account_failures:' . $request->decodedPath() . ':' . hash('sha256', $identifier);
        if ($accountKey !== null && RateLimiter::tooManyAttempts($accountKey, self::ACCOUNT_FAILURES_PER_HOUR)) {
            return $this->tooMany(__('Too many attempts. Please try again later.'), (int) RateLimiter::availableIn($accountKey));
        }

        $response = $next($request);

        // Only FAILED attempts spend the bucket. Counting every attempt meant
        // five ordinary sign-ins inside a minute (a double tap, an account
        // switch, the app retrying after a slow answer) locked the person
        // out with 429 although nothing was guessed; behind the shared
        // proxy address that read as "login stopped" for everyone retrying.
        // The cap still stops guessing: five failures a minute per
        // address+account, and the account cap above across all addresses.
        if (in_array($response->getStatusCode(), [401, 403, 422])) {
            RateLimiter::hit($key, $decayMinutes * 60);
            if ($accountKey !== null) {
                RateLimiter::hit($accountKey, 3600);
            }
            $this->trackFailedAttempt($request);
        } else {
            // A success clears the bucket, so a person who finally typed the
            // right password is not one retry away from a lockout.
            RateLimiter::clear($key);
            $this->clearFailedAttempts($request);
        }

        return $response;
    }

    /**
     * Resolve a unique request signature
     */
    protected function resolveRequestSignature(Request $request): string
    {
        $identifier = $this->getIdentifier($request);

        return 'auth_rate_limit:' .
               // decodedPath(): /api/logi%6e routes to the same action as
            // /api/login but produces a different signature here, so each
            // encoding variant would get its own fresh bucket and the
            // throttle stops being a throttle.
            $request->decodedPath() . ':' .
               $request->ip() . ':' .
               $identifier;
    }

    /**
     * Get identifier from request (email, phone, username)
     */
    protected function getIdentifier(Request $request): string
    {
        // Keep the original precedence (email → phone → username → identity), but
        // normalize the phone so separator-padded variants of the same number
        // (e.g. "+1 (555) 0100" vs "+15550100") collapse into one rate-limit
        // bucket — an attacker cannot dodge the per-number cap by reformatting.
        $registry = app(\App\Support\Auth\AuthMethodRegistry::class);
        // what each available sign-in method says its attempts are about (a normalised number...), asked in registration order
        $byMethod = function (?\App\Contracts\Auth\LoginMethod $method) use ($request): ?string {
            return $method instanceof \App\Contracts\Auth\ThrottlesByIdentifier ? $method->throttleIdentifier($request) : null;
        };
        $fromAnyMethod = function () use ($registry, $byMethod): ?string {
            foreach ($registry->available() as $method) {
                if (($identifier = $byMethod($method)) !== null) {
                    return $identifier;
                }
            }

            return null;
        };

        // a value that is not a scalar (email[]=x) is no identifier: it falls to the next field, as if it were absent
        $scalar = static fn (mixed $v): ?string => is_string($v) ? $v : (is_int($v) ? (string) $v : null);

        $email = $scalar($request->input('email'));
        $email = $email !== null && $email !== '' ? mb_strtolower(trim($email)) : $email;

        // The bucket is the field the login TYPE actually authenticates by. With the fixed precedence below alone, a guesser posts
        // type=phone_pass, the victim's phone and a different random email every time: each request lands in a new bucket and the
        // victim's password is guessed with no limit at all .
        $type = strtolower($scalar($request->input('type')) ?? '');
        $byType = match (true) {
            str_contains($type, 'email') => $email,
            default => $byMethod($registry->findForRequest($type)),
        };

        return $byType ??
               $email ??
               $fromAnyMethod() ??
               $scalar($request->input('username')) ??
               $scalar($request->input('identity')) ??
               // No identifier in the body (some social sign-ins): bucket by
               // the device the app names, never one shared 'anonymous'
               // bucket for every caller behind the proxy address.
               (($device = $scalar($request->input('device_token')) ?? $scalar($request->header('X-Device-Token'))) !== null && $device !== ''
                   ? 'device:' . hash('sha256', $device)
                   : 'anonymous');
    }

    /**
     * Track failed authentication attempts
     */
    protected function trackFailedAttempt(Request $request): void
    {
        $key = 'failed_auth:' . $request->ip();

        RateLimiter::hit($key, 3600); // Track for 1 hour

        $attempts = RateLimiter::attempts($key);

        // If too many failed attempts from this IP, log as potential attack
        if ($attempts > 10) {
            Log::alert('Multiple failed authentication attempts detected', [
                'ip' => $request->ip(),
                'attempts' => $attempts,
                'endpoint' => $request->path(),
                'user_agent' => $request->userAgent(),
                'identifier_hash' => $this->loggable($this->getIdentifier($request)),
                'last_hour' => true
            ]);
        }
    }

    /**
     * What the log may say about the account a request was about: a short keyed hash, never the email, phone or username itself (a client's log is read by its
     * operators and shipped to third parties). The key is the application's: a plain hash of a phone number is found by trying every number (a whole country's
     * range in a minute), so whoever holds the log alone cannot go back. The same account always gives the same value on one server, so an operator can still tell that
     * two lines are one target.
     */
    private function loggable(string $identifier): string
    {
        return $identifier === 'anonymous' ? $identifier : substr(hash_hmac('sha256', $identifier, (string) config('app.key')), 0, 12);
    }

    /**
     * Clear failed attempts on successful auth
     */
    protected function clearFailedAttempts(Request $request): void
    {
        $key = 'failed_auth:' . $request->ip();
        RateLimiter::clear($key);
    }

    /** the API's one 429 body (success, message, data, code) plus the Retry-After header; `retry_after` also stays at the top level for the installed apps */
    private function tooMany(string $message, int $seconds)
    {
        $response = \App\Services\Http\ApiResponseService::error('common.throttled', [], 429, ['retry_after' => $seconds], [], $message);
        $response->setData(array_merge($response->getData(true), ['retry_after' => $seconds]));
        $response->header('Retry-After', (string) $seconds);

        return $response;
    }
}
