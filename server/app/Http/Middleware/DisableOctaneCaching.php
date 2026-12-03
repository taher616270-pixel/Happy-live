<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class DisableOctaneCaching
{
    /**
     * Handle an incoming request.
     *
     * This middleware is attached to exactly two routes
     * 
     * and, until this fix, ran `Cache::flush()` (the WHOLE store — Redis-cached
     * settings, Firebase tokens, scheduler withoutOverlapping locks, every
     * Cache::forever) BEFORE AND AFTER every request to either route — on
     * top of, and undermining, the controller's own scoped
     * invalidation of the one key those actions actually need to forget.
     * What this middleware is actually for — telling the admin's browser not
     * to cache the JSON response — needs none of that; only the headers below.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        // Add headers to prevent caching
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Expires', '0');

        return $response;
    }
}
