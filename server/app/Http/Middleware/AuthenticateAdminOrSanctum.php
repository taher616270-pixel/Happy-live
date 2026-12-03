<?php

namespace App\Http\Middleware;

use Closure;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Auth gate for the /api/search/* enumeration endpoints, which serve TWO
 * distinct callers:
 *
 *  1. The admin panel's select2 ajax dropdowns (scoped form,
 *     area/portal forms, ...) — a session on the 'admin' guard.
 *  2. The mobile app — a Sanctum bearer token.
 *
 * When these routes were (correctly) pulled behind auth:sanctum, caller #1
 * broke silently: Sanctum only checks the web guard, the panel
 * session lives on 'admin', so every panel dropdown started getting 401 and
 * rendered empty (the bug the owner hit on the scoped form).
 *
 * An authenticated admin session passes as-is. Everyone else goes through the
 * exact same sanctum + latest-token pipeline as before — the app-facing
 * behavior is unchanged.
 */
class AuthenticateAdminOrSanctum
{
    public function handle(Request $request, Closure $next): Response
    {
        if (AdminFacade::user()) {
            return $next($request);
        }

        return app(Authenticate::class)->handle(
            $request,
            fn ($req) => app(CheckLatestToken::class)->handle($req, $next),
            'sanctum'
        );
    }
}