<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Closure;
use Illuminate\Foundation\Console\RouteListCommand;

/**
 * `route:list` that survives a controller whose constructor refuses.
 *
 * Laravel builds the middleware column by instantiating each route's controller (controller middleware is declared in the constructor).
 * Many feature controllers check their feature switch in the constructor and abort(403) when it is closed, so on a server where a feature
 * is installed but closed the whole listing died with "This feature has not been activated for you". The request path is guarded by
 * middleware (FeatureRouteGuard); the listing only needs to know the routes exist. A controller that refuses keeps
 * its declared middleware in the column and the listing goes on.
 */
class RouteList extends RouteListCommand
{
    protected function getMiddleware($route)
    {
        try {
            return parent::getMiddleware($route);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException) {
            // only a controller that abort()s in its constructor (a feature switch) is let through; a controller or action
            // that does not exist must still break the listing
            return collect($route->middleware())
                ->map(static fn ($middleware) => $middleware instanceof Closure ? 'Closure' : $middleware)
                ->implode("\n");
        }
    }
}
