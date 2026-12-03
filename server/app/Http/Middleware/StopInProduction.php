<?php

namespace App\Http\Middleware;

use App\Providers\RouteServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class StopInProduction
{

    public function handle(Request $request, \Closure $next, ...$guards)
    {
        if (config('app.env') == 'production' && $this->isBlock()) abort(403, __('something went wrong'));

        return $next($request);
    }

    /**
     * The path the router actually matches, normalised for a substring comparison: decoded once (Laravel's UriValidator
     * matches rawurldecode($path), so /admin/helpers%2Fscaffold and /admin/%68elpers/scaffold resolve to the same route as
     * the plain spelling -- the same parity as AdminRbacGuard's decodedPath()), slashes collapsed, lower-cased.
     * request()->url() stays percent-encoded, so a substring test on it never saw the encoded spellings.
     */
    public static function normalisedPath(Request $request): string
    {
        return strtolower(trim(preg_replace('#/+#', '/', $request->decodedPath()), '/'));
    }

    /**
     * Check if the current route should be blocked in production
     */
    public function isBlock(): bool
    {
        $blockProductionRoutes = [
            // Test & Debug Routes
            'test-pusher-config',
            'firebase-config',
            'test-fcm',
            'test-branch',
            'test-push',
            'public-test',
            'public-official-test',
            'send_test_notifications',

            // Debug Routes
            'debug/force-pusher',
            'debug/test-user',
            'debug-request',
            '__debugbar',
        ];

        foreach ($blockProductionRoutes as $route) {
            if (str_contains(self::normalisedPath(request()), $route)) {
                \Log::warning('Blocked production route access attempt', [
                    'route' => $route,
                    'url' => request()->url(),
                    'ip' => request()->ip(),
                    'user_agent' => request()->userAgent(),
                    'time' => now(),
                ]);
                return true;
            }
        }

        return false;
    }

}
