<?php

namespace Modules\PaymentGateways\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\PaymentGateways\Support\ChargingAgents;
use Symfony\Component\HttpFoundation\Response;

/**
 * `charging-agents`: the route exists only on a server that has charging agents (ChargingAgents::available()). Without them the page or the
 * call has nothing to show and its query would fail on the missing agencies table, so the answer is the clean 404 of a route that is not there
 * (a JSON 404 for the app and the API).
 */
class RequireChargingAgents
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! ChargingAgents::available()) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return \App\Helpers\Common::apiResponse(false, __('This feature has not been activated for you'), null, 404);
            }

            abort(404);
        }

        return $next($request);
    }
}
