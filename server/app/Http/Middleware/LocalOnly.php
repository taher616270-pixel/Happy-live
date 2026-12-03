<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class LocalOnly
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next)
    {
        // Allow-list, not a deny-list. The old form only blocked the literal
        // string 'production', so `staging`, `prod`, a typo or an empty APP_ENV
        // all opened these routes in production.
        if (! app()->environment(['local', 'testing'])) {
            abort(403, __('This route is not available in this environment'));
        }

        return $next($request);
    }
}
