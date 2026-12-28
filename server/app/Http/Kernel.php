<?php

namespace App\Http;

use App\Http\Middleware\IpMiddleware;
use App\Http\Middleware\AuthenticateWeb;
use App\Http\Middleware\AdminIpMiddleware;
use App\Http\Middleware\DisablePjaxForOctane;
use App\Http\Middleware\RecoverPjaxExitResponse;
use App\Http\Middleware\GeneralBanMiddleware;
use App\Http\Middleware\AdminGeneralBanMiddleware;
use Illuminate\Foundation\Http\Kernel as HttpKernel;


class Kernel extends HttpKernel
{
    /**
     * The application's global HTTP middleware stack.
     *
     * These middleware are run during every request to your application.
     *
     * @var array<int, class-string|string>
     */
    protected $middleware = [
        // First, so a panel request that kills the worker still leaves
        // its start line behind (see AdminPageProbe).
        \App\Http\Middleware\AdminPageProbe::class,
        \App\Http\Middleware\ServerTimingHeader::class,
        \App\Http\Middleware\RequestId::class,
        // FIRST real work each request: clear the Octane-sticky
        // User::$withoutAppends poison (empty avatars app-wide otherwise).
        \App\Http\Middleware\ResetUserAppends::class,
        // \App\Http\Middleware\TrustHosts::class,
        \App\Http\Middleware\TrustProxies::class,
        \Illuminate\Http\Middleware\HandleCors::class,
        \App\Http\Middleware\PreventRequestsDuringMaintenance::class,
        \Illuminate\Foundation\Http\Middleware\ValidatePostSize::class,
        \App\Http\Middleware\TrimStrings::class,
        \Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull::class,
        \App\Http\Middleware\OctaneCacheClearing::class,
        // A closed feature's panel screens answer 403 in every portal.
        \App\Http\Middleware\FeatureScreenGuard::class,
        DisablePjaxForOctane::class,
        // Wraps everything downstream: Encore\Admin\Middleware\Pjax::respond()
        // still exit()s on ordinary (non-pjax) permission-denial and
        // grid-page-overflow requests even with the X-PJAX header stripped
        // above. See RecoverPjaxExitResponse for what that exit() does under
        // Swoole and why it needs to sit this early.
        RecoverPjaxExitResponse::class,
        \App\Http\Middleware\SecurityHeaders::class,
    ];

    /**
     * The application's route middleware groups.
     *
     * @var array<string, array<int, class-string|string>>
     */
    protected $middlewareGroups = [
        'web' => [
            \App\Http\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            // \Illuminate\Session\Middleware\AuthenticateSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\VerifyCsrfToken::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            // After routing: the same guard, now also reading the matched route's registered uri.
            \App\Http\Middleware\FeatureScreenGuard::class,
            // A panel form saves whole or not at all: a refused save rolls back the plain fields it already wrote.
            \App\Http\Middleware\AtomicPanelFormSave::class,
        ],

        'api' => [
            \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class,
            'throttle:api',
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            \App\Http\Middleware\LogApiRequestResponse::class,
            // Language resolution belongs to EVERY API response, not to the 17
            // route groups that happened to opt in. Endpoints outside those
            // groups were silently
            // served on config('app.locale') no matter what the client asked
            // for, which also poisoned users.lan — the column that drives push
            // notification language — with 'en'.
            \App\Http\Middleware\Localization::class,
            'ip' => IpMiddleware::class,
            // Central feature/module gate. Closing a feature from the panel used
            // to hide the icon only -- every route behind it stayed callable by
            // path. This resolves the owning feature from ONE map
            // (FeatureRouteGuard::ROUTE_FEATURE_MAP) instead of a condition each
            // controller has to remember. Routes that are not feature-owned, and
            // features with no row on this install, pass straight through.
            \App\Http\Middleware\FeatureRouteGuard::class,
        ],
    ];

    /**
     * The priority-sorted list of middleware.
     *
     * Forces the listed middleware to sort in this order, whatever order the
     * route/group happens to declare them in.
     *
     * A VERBATIM copy of Illuminate\Foundation\Http\Kernel::$middlewarePriority. The property is overridden wholesale, not merged,
     * so anything omitted here loses its priority slot entirely.
     *
     * @var array<int, class-string>
     */
    protected $middlewarePriority = [
        \Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests::class,
        \Illuminate\Cookie\Middleware\EncryptCookies::class,
        \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
        \Illuminate\Routing\Middleware\ThrottleRequests::class,
        \Illuminate\Routing\Middleware\ThrottleRequestsWithRedis::class,
        \Illuminate\Contracts\Session\Middleware\AuthenticatesSessions::class,
        \Illuminate\Routing\Middleware\SubstituteBindings::class,
        \Illuminate\Auth\Middleware\Authorize::class,
    ];

    /**
     * The application's route middleware.
     *
     * These middleware may be assigned to groups or used individually.
     *
     * @var array<string, class-string|string>
     */
    protected $routeMiddleware = [
        'auth' => \App\Http\Middleware\Authenticate::class,
        'auth.basic' => \Illuminate\Auth\Middleware\AuthenticateWithBasicAuth::class,
        'cache.headers' => \Illuminate\Http\Middleware\SetCacheHeaders::class,
        'can' => \Illuminate\Auth\Middleware\Authorize::class,
        'guest' => \App\Http\Middleware\RedirectIfAuthenticated::class,
        'password.confirm' => \Illuminate\Auth\Middleware\RequirePassword::class,
        'signed' => \Illuminate\Routing\Middleware\ValidateSignature::class,
        'throttle' => \Illuminate\Routing\Middleware\ThrottleRequests::class,
        'verified' => \Illuminate\Auth\Middleware\EnsureEmailIsVerified::class,
        'localization' => \App\Http\Middleware\Localization::class,
        // Every panel/portal route group (admin, tenant, feature portals,
        // portal admin, entity, and every Module's web.php — ~40 call
        // sites) references this alias by the string 'multiLanguage', not by
        // class name. The vendor's KevinSoft\MultiLanguage\Middlewares\
        // MultiLanguageMiddleware only reads a raw Cookie/config array (no
        // URL param, no header, no session, no Arabic-first fallback) and
        // ran LAST in every one of those route groups, so it silently
        // overwrote whatever locale our own middleware had just set. Rather
        // than edit every one of those ~40 route files, the alias itself now
        // resolves to our middleware — every existing route group keeps
        // working unmodified but gets the correct behaviour.
        'multiLanguage' => \App\Http\Middleware\EnhancedMultiLanguage::class,
        'enhancedMultiLanguage' => \App\Http\Middleware\EnhancedMultiLanguage::class,
        'ip' => IpMiddleware::class,
        'adminIp' => AdminIpMiddleware::class,
        'admin.access' => \App\Http\Middleware\AdminAccessControl::class,
        'generalBan' => GeneralBanMiddleware::class,
        'adminGeneralBan' => AdminGeneralBanMiddleware::class,
        'checkLatestToken' => \App\Http\Middleware\CheckLatestToken::class,
        'adminOrSanctum' => \App\Http\Middleware\AuthenticateAdminOrSanctum::class,
        'panelAdmin' => \App\Http\Middleware\EnsurePanelAdmin::class,
        //        'rate_limiting' => \App\Http\Middleware\RateLimitingMiddleware::class,
        'appFeatureEnable' => \App\Http\Middleware\AppFeatureEnable::class,
        'featureGuard' => \App\Http\Middleware\FeatureRouteGuard::class,
        // Idempotency-key layer on the endpoints that must not run twice — see
        // App\Http\Middleware\EnsureIdempotentRequest.
        'idempotent' => \App\Http\Middleware\EnsureIdempotentRequest::class,

        'admin.auth' => AuthenticateWeb::class,
        'portal.type' => \App\Http\Middleware\EnsureAdminPortalType::class,
        'admin.rbac' => \App\Http\Middleware\AdminRbacGuard::class,
        'production.error' => \App\Http\Middleware\StopInProduction::class,
        'banned' => \App\Http\Middleware\EnforceBanRestriction::class,
        'local' => \App\Http\Middleware\LocalOnly::class,
        'update.last.seen' => \App\Http\Middleware\UpdateLastSeen::class,

        'module.on' => \App\Http\Middleware\ModuleOn::class,
        'auth.rate.limit' => \App\Http\Middleware\AuthRateLimiter::class,
        'http.cache' => \App\Http\Middleware\HttpCacheHeaders::class,
        'gzip' => \App\Http\Middleware\CompressResponse::class,
    ];
}
