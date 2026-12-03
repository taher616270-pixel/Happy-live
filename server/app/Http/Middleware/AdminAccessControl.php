<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class AdminAccessControl
{
    public function __construct(private RateLimiter $limiter)
    {
    }

    /**
     * The panel's request limit.
     *
     * It used to be 30 requests a minute per IP, which a person clicking through the panel trips: every
     * pjax navigation is a request, and so is every widget a page loads over ajax (the dashboard alone fires
     * 22). It is now 600 a minute, counted per signed-in admin (the account is who is asking; an office behind one
     * IP is not one client) and per IP only for the request that has no account yet (the login page). Logging in
     * keeps its own, much tighter limit: throttle:admin-login, 5 a minute.
     *
     * The 429 used to be thrown INSIDE the try that is there to let the panel through when the cache is down - and
     * that catch is for \Throwable, which an HttpException is: the limit never answered anything but 200. The count
     * is taken inside the try, the verdict outside it.
     *
     * The count is Laravel's own RateLimiter::hit(). A hand-made add() + increment() has a window of its own: if the
     * key expires between the two calls, INCRBY (Redis) recreates it WITHOUT a TTL, and that admin is limited for ever.
     * hit() knows this and puts the TTL back when the increment is the one that created the key.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next, string $maxAttempts = '600', string $decayMinutes = '1'): Response
    {
        $ip = $request->ip();

        $allowedIps = config('admin.allowed_ips');
        if (is_array($allowedIps) && count($allowedIps) > 0 && !in_array($ip, $allowedIps, true)) {
            Log::warning('Admin access blocked by IP allowlist', [
                'ip' => $ip,
                'path' => $request->path(),
                'user_agent' => $request->userAgent(),
            ]);

            abort(403);
        }

        $adminId = Auth::guard('admin')->id();
        $key = $adminId ? 'admin_access:user:' . $adminId : 'admin_access:' . $ip;

        $attempts = 0;

        $decaySeconds = max(1, (int) $decayMinutes * 60);

        try {
            // a fixed window that opens at the first request and is never pushed forward by the ones inside it
            $attempts = (int) $this->limiter->hit($key, $decaySeconds);
        } catch (\Throwable $e) {
            Log::error('Admin access control fail-open: cache unavailable', [
                'ip' => $ip,
                'path' => $request->path(),
                'error' => $e->getMessage(),
            ]);
        }

        if ($attempts > (int) $maxAttempts) {
            Log::warning('Admin access rate limit exceeded', [
                'ip' => $ip,
                'admin_id' => $adminId,
                'path' => $request->path(),
                'user_agent' => $request->userAgent(),
                'attempts' => $attempts,
            ]);

            abort(429, '', ['Retry-After' => (string) $this->retryAfter($key, $decaySeconds)]);
        }

        return $next($request);
    }

    private function retryAfter(string $key, int $decaySeconds): int
    {
        try {
            $left = (int) $this->limiter->availableIn($key);
        } catch (\Throwable $e) {
            $left = 0;
        }

        return $left > 0 ? min($left, $decaySeconds) : $decaySeconds;
    }
}
