<?php

namespace App\Http\Middleware;

use Encore\Admin\Auth\Permission as Checker;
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
