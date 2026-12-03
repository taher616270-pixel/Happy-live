<?php

namespace Modules\PaymentGateways\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\PaymentGateways\Services\GatewayRegistry;
use Symfony\Component\HttpFoundation\Response;

/**
 * `gateway.offered:<type>`: the route exists only while that gateway's driver is offered. A gateway that is not offered (no purchase starts in the
 * app) has no page and no callback that could mark an order paid: the answer is the same 404 as a route that is not there.
 */
class RequireOfferedGateway
{
    public function handle(Request $request, Closure $next, string $type): Response
    {
        $driver = app(GatewayRegistry::class)->find($type);

        if ($driver === null || ! $driver->offered()) {
            abort(404);
        }

        return $next($request);
    }
}
