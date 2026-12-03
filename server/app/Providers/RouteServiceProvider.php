<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to the "home" route for your application.
     *
     * This is used by Laravel authentication to redirect users after login.
     *
     * @var string
     */
    public const HOME = '/home';

    /**
     * Define your route model bindings, pattern filters, etc.
     *
     * @return void
     */
    public function boot()
    {
        $this->configureRateLimiting();

        $this->routes(function () {
            Route::prefix('api')
                ->middleware('api')
                ->namespace($this->namespace)
                ->group(base_path('routes/api.php'));

            // ⚠️ TEMPORARY: Load test tokens route (only in non-production)
            if (config('app.env') !== 'production' && file_exists(base_path('routes/load-test-tokens.php'))) {
                Route::prefix('api')
                    ->middleware(['api'])
                    ->group(base_path('routes/load-test-tokens.php'));
            }

            // A feature's provider-to-server callbacks (slots.routes.provider_callbacks of its feature.json, today the
            // an add-on's provider callbacks) are mounted HERE, at this exact spot, because a module
            // provider boots after this callback and its routes would land behind routes/web.php. They are mounted on
            // both paths the providers are known to use: some providers omit the /api prefix. Neither mount has been proven dead: nothing in the stack records the request path
            // for these routes, so the bare alias stays until traffic is actually measured. A base without such a
            // feature mounts nothing.
            foreach (\App\Features\FeatureRegistry::make()->all() as $manifest) {
                $file = $manifest['slots']['routes']['provider_callbacks']['file'] ?? null;
                $module = (string) ($manifest['module'] ?? '');
                if (! is_string($file) || $module === '' || ! is_file(base_path("Modules/{$module}/{$file}"))) {
                    continue;
                }
                foreach (['api', ''] as $mountPrefix) {
                    Route::prefix($mountPrefix)
                        ->middleware('api')
                        ->namespace($this->namespace)
                        ->group(base_path("Modules/{$module}/{$file}"));
                }
            }

            Route::middleware(['web', 'throttle:40,1'])
                ->namespace($this->namespace)
                ->group(base_path('routes/web.php'));
        });
    }

    /**
     * Configure the rate limiters for the application.
     *
     * @return void
     */
    protected function configureRateLimiting()
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(90)->by(optional($request->user())->id ?: $request->ip());
        });

        // Linking a way of signing in to the signed-in account (POST account/bind) checks a platform token, a code or a Firebase proof for the number,
        // some of it against an outside service: ten a minute per account, on a counter of its own that the general 'api' budget does not share.
        // The router runs this throttle right behind throttle:api, before the language middleware, so the refusal is worded in the language
        // the request asked for here.
        RateLimiter::for('account-bind', function (Request $request) {
            return Limit::perMinute(10)->by('account-bind:' . (optional($request->user())->id ?: $request->ip()))
                ->response(fn (Request $r, array $headers) => response()->json(['message' => __('Too many attempts. Please try again later.', [], \App\Models\Language::forRequest($r)), 'error' => 'rate_limited', 'retry_after' => (int) ($headers['Retry-After'] ?? 60)], 429, $headers));
        });

        // The realtime sign-in (POST api/broadcasting/auth and user-auth) has its own counter, so a busy app that spent the 'api' budget can still
        // open its socket. It runs before the sanctum guard, so it is keyed by the token itself (a phone), else by the address. 120 a minute: a
        // reconnect loop is bounded, a normal phone signs in a handful of times. The refusal is an explicit 429 with a retry hint. It is built
        // before Localization runs (the router sorts a named throttle ahead of the group's middleware), so the sentence is worded in the
        // language the request asked for here, by the one resolver the API uses (Language::forRequest), not in the language of the server.
        RateLimiter::for('realtime-auth', function (Request $request) {
            $token = (string) $request->bearerToken();

            return Limit::perMinute(120)->by('realtime-auth:' . ($token !== '' ? sha1($token) : $request->ip()))
                ->response(fn (Request $r, array $headers) => response()->json(['message' => __('Too many attempts. Please try again later.', [], \App\Models\Language::forRequest($r)), 'error' => 'rate_limited', 'retry_after' => (int) ($headers['Retry-After'] ?? 60)], 429, $headers));
        });

        RateLimiter::for('auth-login', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip());
        });

        RateLimiter::for('auth-register', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip());
        });

        RateLimiter::for('admin-login', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip());
        });

        // the «send a test» buttons of Third Party (a test email, a test push) deliver to a destination the admin types: five a minute per
        // admin. A named limiter, not 'throttle:5,1': an unnamed one keys on the user alone, so it would share its counter with every
        // other throttled panel route and the sixth click of a busy admin would be refused after browsing.
        RateLimiter::for('panel-test-send', function (Request $request) {
            return Limit::perMinute(5)->by('test-send:' . (\Illuminate\Support\Facades\Auth::guard('admin')->id() ?: $request->ip()));
        });

        // <x-panel.user-picker> asks who a typed UID is while the admin types: sixty a minute per admin (a UID cannot be walked through faster than a person types).
        RateLimiter::for('panel-user-lookup', function (Request $request) {
            return Limit::perMinute(60)->by('user-lookup:' . (\Illuminate\Support\Facades\Auth::guard('admin')->id() ?: $request->ip()));
        });

        // POST each role portal's login is limited by App\Http\Middleware\ThrottleFailedPortalLogins
        // (failed attempts only), not by a named limiter: a limiter counts every request.

        RateLimiter::for('auth-otp', function (Request $request) {
            return Limit::perMinute(3)->by($request->ip());
        });
    }
}
