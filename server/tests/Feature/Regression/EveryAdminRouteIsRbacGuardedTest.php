<?php

namespace Tests\Feature\Regression;

use Illuminate\Support\Facades\Route;

/**
 * AdminRbacGuard is the single choke point for admin authorization. It is
 * pushed onto laravel-admin's 'admin' middleware group in AppServiceProvider,
 * but every portal declares its own stack around 'admin.auth' instead - so
 * each portal, and each route group inside one, has to list the guard
 * explicitly, and each one was a separate chance to forget.
 *
 * They were forgotten repeatedly: portals shipped unguarded, and a fix that
 * added the guard to some of a portal's route groups missed the others.
 *
 * This walks the real route table rather than any route file, so a new portal
 * or a new group inside an existing one fails here instead of shipping open.
 */
class EveryAdminRouteIsRbacGuardedTest extends RegressionTestCase
{
    protected function requiredTables(): array
    {
        return ['users'];
    }

    public function test_no_admin_authenticated_route_is_missing_the_rbac_guard(): void
    {
        $unguarded = [];

        foreach (Route::getRoutes() as $route) {
            $middleware = $route->gatherMiddleware();

            $isAdminSurface = in_array('admin.auth', $middleware, true)
                || in_array('admin', $middleware, true);

            if (! $isAdminSurface) {
                continue;
            }

            // The 'admin' group carries the guard via AppServiceProvider.
            $guarded = in_array('admin.rbac', $middleware, true)
                || in_array('admin', $middleware, true);

            if (! $guarded) {
                $unguarded[] = implode('|', $route->methods()) . ' ' . $route->uri();
            }
        }

        sort($unguarded);

        $this->assertSame(
            [],
            $unguarded,
            "These admin-authenticated routes run with no RBAC guard:\n  " . implode("\n  ", $unguarded)
        );
    }
}
