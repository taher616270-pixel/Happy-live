<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        if ($request->is('agency-application')) {
            // The app's Create Agency form is this page inside the web
            // app's iframe (happy-live.pages.dev): SAMEORIGIN made the
            // browser refuse to show it there. Only the app's own web
            // origins may frame it; everywhere else stays SAMEORIGIN.
            $response->headers->remove('X-Frame-Options');
            $response->headers->set(
                'Content-Security-Policy',
                "frame-ancestors 'self' https://happy-live.pages.dev https://*.happy-live.pages.dev"
            );
        } else {
            $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        }
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $response->headers->set('X-XSS-Protection', '1; mode=block');

        return $response;
    }
}
