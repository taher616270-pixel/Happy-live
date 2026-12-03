<?php

namespace App\Http\Middleware;

use App\Models\Language;
use Closure;
use Illuminate\Http\Request;

class Localization
{
    public const HEADER = 'X-localization';

    /**
     * Resolve the request language once, for every API route.
     *
     * Previously this built a cache key straight out of the request header
     * (`language_enabled_{$header}`) with rememberForever(). Two consequences:
     * every distinct header value wrote a permanent Redis key holding null, and
     * because rememberForever() re-runs the closure on a null hit, an unknown
     * code cost one database query on every single request. Both are gone: the
     * whole table is one bounded cache entry (Language::registry()) and the code
     * is shape-checked before it is used for anything.
     */
    public function handle(Request $request, Closure $next)
    {
        $locale = Language::forRequest($request);

        app()->setLocale($locale);

        return $next($request);
    }
}
