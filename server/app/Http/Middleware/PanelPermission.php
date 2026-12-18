<?php

namespace App\Http\Middleware;

use Closure;
use Encore\Admin\Auth\Permission as Checker;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Middleware\Permission;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * The admin package's permission middleware with one route-level rule added: `admin.permission:denyPortalRoles` on a route group refuses
 * the admin accounts that hold a role registered with PortalRoles `deny_admin` (staff that work from their own portal, never from the
 * platform panel). The package reads such a marker from the route's middleware list and, like any `admin.permission:<method>` marker,
 * runs that check instead of its own path permission check; the role list is read when the request is checked, because the features
 * register their roles after the package has built the panel's route groups.
 */
class PanelPermission extends Permission
{
    public const DENY_PORTAL_ROLES = 'denyPortalRoles';

    /** the panel's shared executors: the package passes them before it reads any route marker (they have no path permission of their own) */
    private const SHARED_EXECUTORS = ['_handle_action_', '_handle_form_', '_handle_selectable_', '_handle_renderable_'];

    /**
     * denyPortalRoles must also stop a portal role at the shared executors: the package lets them through before checkRoutePermission() runs,
     * so a portal account reached `_handle_action_` while every page of the panel refused it.
     */
    public function handle(Request $request, Closure $next, ...$args)
    {
        if (config('admin.check_route_permission') !== false && Admin::user() && $args === [] && $this->isSharedExecutor($request)) {
            $this->checkRoutePermission($request);
        }

        return parent::handle($request, $next, ...$args);
    }

    private function isSharedExecutor(Request $request): bool
    {
        foreach (self::SHARED_EXECUTORS as $path) {
            if ($request->is(trim(admin_base_path($path), '/'))) {
                return true;
            }
        }

        return false;
    }

    public function checkRoutePermission(Request $request)
    {
        $marker = collect($request->route()->middleware())->first(fn ($middleware) => Str::startsWith($middleware, $this->middlewarePrefix));

        if ($marker === $this->middlewarePrefix . self::DENY_PORTAL_ROLES) {
            Checker::deny(\App\Admin\Support\PortalRoles::denyAdminSlugs());

            return true;
        }

        return parent::checkRoutePermission($request);
    }
}
