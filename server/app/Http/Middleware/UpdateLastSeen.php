<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Auth;
use App\Jobs\UpdateUserLastSeenJob;

class UpdateLastSeen
{
    /**
     * Handle an incoming request.
     *
     * The heavy work (the UserSeen listeners and the last_seen_at write) runs in an
     * async queue job so it never blocks the request cycle.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check()) {
            $user = Auth::user();
            // connected now and active today, on every signed-in request (each is at most one cheap write a minute per person)
            try {
                \App\Support\OnlineNow::renew((int) $user->id);
                \App\Support\UserActivityDays::seen($user);
            } catch (\Throwable $e) {
                report($e);   // presence is never worth failing the request
            }
            $cacheKey = 'user_last_seen_' . $user->id;

            // Check cache - extended from 2 to 5 minutes to reduce job frequency
            if (!Cache::has($cacheKey)) {
                // Dispatch async job instead of executing heavy operations in middleware
                // This makes the middleware instant (no waiting for DB operations)
                UpdateUserLastSeenJob::dispatch($user->id);

                // Cache immediately to prevent duplicate job dispatches
                // Extended TTL from 2 to 5 minutes to reduce load
                Cache::put($cacheKey, true, now()->addMinutes(5));
            }
        }

        return $next($request);
    }
}
