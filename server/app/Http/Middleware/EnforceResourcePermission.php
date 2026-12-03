<?php

namespace App\Http\Middleware;

use App\Admin\Controllers\MainController;
use Closure;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces the create/edit/delete permission gate on every resource write that
 * reaches a MainController subclass, from any route file, in any portal.
 *
 * Why this exists at all
 * ---------------------
 * MainController gates its actions by calling Permission::check() inside them.
 * That is not enforcement, it is a convention, and it lost twice:
 *
 *  1. Trait flattening. Any child writing `use HasResourceActions;` re-declares
 *     update()/store()/destroy() INSIDE itself, and PHP gives a trait method
 *     precedence over the inherited one. The child silently drops the parent's
 *     check while still looking like it inherits it. 362 write routes across
 *     166 controllers were open this way.
 *  2. Hand-written overrides. A further 58 write routes belong to controllers
 *     that wrote their own update()/store()/destroy() and simply never called
 *     Permission::check (a feature's own controllers,
 *     the video and prize screens ...). Not a trait problem at all.
 *
 * On top of both: MainController never declared store(). So `create-` was not
 * "mostly" enforced, it was enforced NOWHERE - 168 POST routes over 147
 * controllers. Total unenforced write surface: 420 routes / 183 controllers.
 *
 * Why a controller middleware, and why getMiddleware()
 * ---------------------------------------------------
 * A middleware runs BEFORE the action, so no trait and no override can shadow
 * it, and it attaches through the controller rather than a route file - so it
 * covers all six portals
 * without editing a single route group. Editing those groups is how the guard
 * before this one shipped with holes: each portal declares its own stack around
 * 'admin.auth' instead of the 'admin' group, so a push from AppServiceProvider
 * misses them.
 *
 * The attachment point is MainController::getMiddleware(), NOT a constructor.
 * MainController has no constructor today, and 41 of its subclasses declare
 * their own __construct - all 41 of them without calling parent::__construct().
 * A constructor-based registration would therefore have skipped exactly the
 * highest-value surfaces (UserController x4 portals, feature controllers,
 * FreeUserController, ...) while
 * every test still passed. getMiddleware() is inherited by all 271 controllers
 * in the subtree and overridden by none of them, so it is a real choke point.
 *
 * Idempotent by construction: a controller that already calls Permission::check
 * is simply checked twice against the same slug.
 */
class EnforceResourcePermission
{
    /**
     * Resource action => permission slug prefix.
     *
     * Single source of truth: MainController::getMiddleware() derives the
     * `only` option from these keys, so adding a verb here is enough.
     */
    public const ACTION_PERMISSIONS = [
        'store'   => 'create-',
        'update'  => 'edit-',
        'destroy' => 'delete-',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();

        if (! $route) {
            return $next($request);
        }

        $action = $route->getActionMethod();
        $prefix = self::ACTION_PERMISSIONS[$action] ?? null;

        if ($prefix === null) {
            return $next($request);
        }

        // Already instantiated and cached by Route::controllerMiddleware(),
        // which is what put this middleware in the pipeline in the first place.
        $controller = $route->getController();

        if (! $controller instanceof MainController) {
            return $next($request);
        }

        if ($controller->skipsResourceGuard($action)) {
            return $next($request);
        }

        // Documented exit: a controller with no permission_name has no slug to
        // check. Those are a known, separately-tracked gap (9 controllers /
        // 22 write routes), not something to guess a slug for here - a wrong
        // slug is worse than a known hole because it reads as protection.
        $name = trim((string) $controller->permission_name);

        if ($name === '') {
            return $next($request);
        }

        // Controller middleware runs last in the pipeline, after admin.auth and
        // after AdminRbacGuard, so a null user here means the auth layer let an
        // unauthenticated request through - its problem to report, not ours to
        // mask. Same fail-safe as the sibling guard.
        $user = AdminFacade::user();

        if ($user && $user->cannot($prefix . $name)) {
            abort(403, trans('admin.deny'));
        }

        return $next($request);
    }
}
