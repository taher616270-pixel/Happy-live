<?php

namespace App\Services\Admin;

use Illuminate\Support\Arr;

/**
 * Single source of truth for "can this admin see this sidebar item?"
 * (used by resources/views/vendor/admin/partials/menu.blade.php).
 *
 * Grant paths, in order — each one is sufficient on its own:
 *
 *  1. Super admin (administrator/developer role) sees everything.
 *  2. Explicit admin_role_menu binding: a role bound to the item sees it.
 *  3. Permission slug on the menu row: any role holding that permission sees
 *     it, regardless of which OTHER roles are bound to the row.
 *
 * Path 3 is the structural fix for the "new staff role = empty sidebar" trap
 * Roles created from the panel pick their permissions on
 * the role form, and the menu follows automatically — no manual binding pass.
 * Before this, the blade ran laravel-admin's visible($roles) FIRST, which
 * made bindings a restrictive whitelist: an item bound to ANY role was hidden
 * from every unbound role even when it held the matching permission, so every
 * new role started blind. Bindings are now purely additive.
 *
 * Menu visibility is UX only — writes are enforced by AdminRbacGuard and
 * every page re-checks Permission::check('browse-...') server-side. Rows with
 * NO permission slug (the panel-administration surface: auth/users,
 * auth/roles, auth/permissions, auth/menu, auth/logs, /dev) stay
 * binding-gated on purpose: only explicitly bound roles ever see them.
 *
 * Performance: user permissions come from HasPermissions' cached collection
 * (versioned Redis key, flushed on every role/permission write), so a full
 * sidebar render costs zero extra queries per item.
 */
class MenuVisibility
{
    public static function canSee($user, array $item): bool
    {
        if (!$user) {
            return false;
        }

        // the owner took the row out of the sidebar in Menu Order (it is kept, so an update does not plant it again)
        if (! empty($item['hidden'])) {
            return false;
        }

        // S4: the row belongs to a feature that is switched off (no row is ever deleted, so it comes back with the feature)
        if (\App\Features\PanelMenuGate::default()->hides($item)) {
            return false;
        }

        if ($user->isAdministrator()) {
            return true;
        }

        // a platform-only row (feature.json: platform_only): the administrator is let in above, the '*' grant here, nobody else, whatever the role bindings and permissions say
        if (\App\Features\PanelMenuGate::default()->isPlatformOnly($item)) {
            return $user->can('*');
        }

        $boundRoles = array_column(Arr::get($item, 'roles', []), 'slug');
        if (!empty($boundRoles) && $user->inRoles($boundRoles)) {
            return true;
        }

        $permission = Arr::get($item, 'permission');
        if (!empty($permission) && !self::isPortalOnly($user)) {
            return $user->can($permission);
        }

        return false;
    }

    /**
     * Portal accounts share
     * permission slugs with their own portals but never use the admin
     * sidebar — without this guard the permission path would suddenly
     * surface admin-panel links to portal accounts. Their menu stays
     * binding-only, exactly as before the structural fix.
     *
     * Keyed on admin_users.type, NOT on roles: the
     * portal roles are assignable to panel STAFF (type=employee) through
     * auth/users, and a staff account whose only role is a portal role must
     * still get the permission-driven sidebar. The accounts this guard exists
     * for are the portal logins, which are precisely identified by their type
     * discriminator (the same one portal.type middleware trusts).
     */
    private static function isPortalOnly($user): bool
    {
        $type = $user->type ?? 'employee';

        return !in_array($type, [null, '', 'employee'], true);
    }
}