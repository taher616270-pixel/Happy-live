<?php

namespace App\Http\Middleware;

use App\Models\Admin;
use App\Models\Role;
use Closure;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Central RBAC guard for the admin panel — one choke point on every admin route
 * (vendor Admin::routes(), the custom groups, and the module route files), so
 * enforcement can't be dodged by hitting an un-patched controller.
 *
 * Platform admins (role admin/developer/administrator or the '*' permission) bypass
 * everything. For everyone else it enforces, in order:
 *
 *  1. Super-only surfaces: role/permission/menu management. A non-super cannot
 *     write roles/permissions/menus (closes self-escalation via role editing).
 *  2. Owner / platform-admin ACCOUNT protection: a non-privileged staffer cannot edit/delete a
 *     protected admin account (id=1 or any platform admin), nor assign a privileged role
 *     to anyone (closes self-escalation via role assignment).
 *  3. View-only role: an actor whose permissions are read-only ("browse-" and
 *     "show-" slugs only, no wildcard) is refused every mutating request (write
 *     verbs + the handful of state-changing GET routes), regardless of whether the
 *     target controller checks permissions. This makes a "trial / viewer" role safe.
 *
 * Fail-safe: any role holding even one non-read permission is treated as a writer
 * and passes the view-only gate untouched, so legitimate operators are never
 * locked out.
 */
class AdminRbacGuard
{
    private const WRITE_VERBS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    private const READ_PREFIXES = ['browse-', 'show-'];

    /** Surfaces only a platform admin may touch (write). */
    private const SUPER_ONLY_PREFIXES = [
        'auth/roles', 'auth/permissions', 'auth/menu',
        'super-roles', 'super-permissions',
    ];

    /**
     * Paths whose resource is an app-user account (the `users` table). A
     * user account is deleted by its own owner from the
     * app, or by a platform administrator -- by nobody else. The area and
     * scoped portals lost their destroy routes outright; here the rule also
     * covers an admin-panel role that happens to hold delete-<something>, since
     * every controller below reaches the same Form::destroy on the User model.
     */
    private const USER_ACCOUNT_PATHS = [
        'users',
    ];

    /** Admin-account management paths (target-id protection + super-role assignment). */
    private const ADMIN_USER_PREFIXES = [
        'auth/users', 'admin-users',
    ];

    /**
     * Every path whose rows are panel accounts: the platform's own, the admin-account screens of the features (the PanelSlots
     * 'admin_user.path' entries, portal-relative, including the 301 stubs of their old names) and the screen where each scoped panel manages its
     * delegated sub-accounts (`<segment>/auth-users`). That last one is a DIFFERENT resource from the screens above, registered as
     * Route::resource('auth-users', ...) inside the panel's own prefix group: relativePath() only strips config('admin.route.prefix'), never the
     * panel's segment, so the resolved path literally carries it, and without this entry the owner / platform-admin protection
     * (handle() step 2) never ran for it (a sub-account editor could take over the platform bootstrap account through PUT <segment>/auth-users/{id}).
     *
     * @return list<string>
     */
    public static function adminUserPrefixes(): array
    {
        return array_values(array_unique(array_merge(
            self::ADMIN_USER_PREFIXES,
            array_column(\App\Admin\Support\PanelSlots::all('admin_user.path'), 'path'),
            array_map(fn (string $segment) => $segment . '/auth-users', \App\Http\Middleware\AuthenticateWeb::tenantSegments()),
        )));
    }

    /** Benign writes a view-only user still needs to function. */
    private const VIEWONLY_ALLOW = [
        'auth/logout', 'logout', 'locale', 'save-fcm-token', 'my-notifications',
    ];

    /**
     * Operations / maintenance surfaces that answer to NO permission slug.
     *
     * These are registered with a bare Route::middleware(['admin']) outside
     * config('admin.route.middleware'), in routes/web.php, routes/api.php and
     * three Module route files. That group DOES carry this guard (pushed onto
     * it in AppServiceProvider::boot), but it carries no per-route permission
     * requirement at all: the vendor's bare 'admin.permission' entry falls back
     * to "does this actor hold ANY permission whose http_path is empty?", and
     * an empty http_path is what practically every seeded row has -- so the
     * check passes for every staffer with any one permission.
     *
     * Net effect before this list: an admin holding a single unrelated
     * permission (say one unrelated browse-<screen> slug) could read any settings row including stored
     * credentials (get-setting/{key}), or restart queues.
     *
     * None of these paths is in the admin menu (AdminMenuRebuildSeeder), so no
     * staff role can reach them from the UI; their only real callers are the
     * platform admin/developer running maintenance. They are therefore denied
     * outright -- read AND write -- to everyone who is not a platform admin,
     * rather than being mapped to a slug that does not exist.
     *
     * Prefix semantics (pathStartsWith), so '{key}' / '{queue}' / '{id}'
     * parameter segments and the /preview + /run sub-pages are covered by the
     * bare path.
     */
    private const OPS_SUPER_ONLY = [
        // Raw settings read: settings()->get($key) returns stored
        // credentials, S3 keys and every other secret mirrored into `settings`.
        'get-setting',

        // Process / cache / queue control and debug switches.
        'octane', 'restart-queues', 'queue-control',
        'queue-monitor', 'kit-library', 'app-kit-library', 'request-log-toggle', 'auth/logs',
    ];

    /**
     * Middleware that only ever appears on a real panel/portal MOUNT.
     *
     * Every group that mounts admin-panel screens -- app/Admin/routes.php
     * (three groups), Admin::routes() via
     * config('admin.route.middleware'), the scoped portal groups, and
     * the 25 Modules/<X>/Routes/web.php groups -- carries at least one of
     * these. A route that is on the vendor 'admin' middleware GROUP and
     * carries none of them was hand-rolled with a bare
     * Route::middleware(['admin']) and answers to no permission slug at all
     * (see isUngatedBareMount). Only these few routes are
     * affected; the panel routes that carry a mount marker are untouched.
     *
     * Rot direction is deliberate: if a future panel group forgets its whole
     * stack, its routes become platform-admin-only -- a visible 403 -- rather
     * than silently open. The failure mode is closed.
     */
    private const PANEL_MOUNT_MIDDLEWARE = [
        'admin.rbac', 'adminIp', 'admin.access',
        'enhancedMultiLanguage', 'multiLanguage',
    ];

    /** Same, for the parameterised ones. */
    private const PANEL_MOUNT_MIDDLEWARE_PREFIXES = ['admin.permission:', 'portal.type:'];

    /**
     * The one bare mount that authorises itself, and must stay reachable.
     *
     * OctaneGridSortableController::sort() resolves the target model to a
     * permission_name and calls can('edit-<name>') before touching a row
     * (app/Admin/Controllers/OctaneGridSortableController.php:56-60), so it
     * already enforces exactly what the panel enforces. Denying it would take
     * drag-and-drop grid reordering away from every legitimate operator.
     *
     * An explicit allowlist rather than a heuristic: a new entry is a
     * deliberate act, and forgetting one costs a 403, not a bypass.
     */
    private const SELF_AUTHORIZING_BARE_MOUNTS = [
        // Admin-relative, i.e. what relativePath() returns: the route is
        // registered at 'admin/_grid-sortable_' and the 'admin' prefix is
        // already stripped by the time this list is consulted.
        '_grid-sortable_',
    ];

    /**
     * Markers of state-mutating GET routes (blocked for view-only actors).
     *
     * a 'confirm' permission removed : the
     * route is POST now (app/Admin/routes.php), so isWrite() already
     * classifies it as a write by verb - this list exists only for routes
     * that must stay GET.
     */
    private const GET_MUTATION_MARKERS = ['/accept', '/reject'];

    /**
     * Every refusal of this guard is logged: "permission denied" used to leave no line behind, so a report could not
     * be traced to the rule that fired. Ids and the rule's own words only - never the request body. At `error`, because every
     * client runs LOG_LEVEL=error and a line below it is written to nothing.
     */
    private function deny(Request $request, string $message): never
    {
        \Illuminate\Support\Facades\Log::error('rbac guard refused', [
            'message' => $message,
            'method' => $request->method(),
            'path' => $request->path(),
            'admin_id' => AdminFacade::user()?->id,
            'admin_type' => AdminFacade::user()?->type,
        ]);

        abort(403, $message);
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = AdminFacade::user();

        // Unauthenticated -> auth middleware handles it; nothing to guard here.
        if (! $user) {
            return $next($request);
        }

        // Platform admins are unrestricted.
        if ($this->isSuper($user)) {
            return $next($request);
        }

        $path = $this->relativePath($request);
        $isWrite = $this->isWrite($request);

        // 0a) Un-gated bare mounts: platform admins only, both verbs.
        //
        // Structural successor to OPS_SUPER_ONLY below. That list is a
        // hand-written set of path strings, and it was measured
        // to have missed eight routes registered the same way after it was
        // written -- among them a charge-download route and
        // /admin/entity-export-report, both of which handed every entity's
        // charge and target figures to an actor holding nothing but
        // a browse-<screen> slug (proven over HTTP in
        // Tests\Feature\Regression\EmptyHttpPathGrantsBareAdminRoutesTest).
        //
        // This rule reads the route's own middleware at request time instead,
        // so a route added tomorrow with a bare Route::middleware(['admin'])
        // is refused the moment it is registered, with nothing to remember.
        // OPS_SUPER_ONLY is kept underneath: it is now redundant for every one
        // of its entries, and that redundancy is the point.
        if ($this->isUngatedBareMount($request, $path)) {
            $this->deny($request, __('Restricted to platform administrators.'));
        }

        // 0) Operations/maintenance surfaces: platform admins only, both verbs.
        // Placed before every other rule because these paths carry no slug of
        // their own -- there is nothing further down this method that would
        // ever refuse them.
        // plus the maintenance URLs the features registered (ops.super_only)
        foreach (array_merge(self::OPS_SUPER_ONLY, array_column(\App\Admin\Support\PanelSlots::all('ops.super_only'), 'path')) as $opsPath) {
            if ($this->pathStartsWith($path, $opsPath)) {
                $this->deny($request, __('Restricted to platform administrators.'));
            }
        }

        // 1) Super-only management surfaces.
        foreach (self::SUPER_ONLY_PREFIXES as $p) {
            if ($this->pathStartsWith($path, $p)) {
                if ($isWrite) {
                    $this->deny($request, __('Restricted to platform administrators.'));
                }
            }
        }

        // 1b) App-user accounts are deletable only by their owner (from the app,
        // api/account/delete) or by a platform administrator. Platform admins
        // already returned above, so anyone still here is not one.
        if ($request->isMethod('delete') && $this->touchesUserAccount($path)) {
            $this->deny($request, __('Only a platform administrator can delete a user account.'));
        }

        // 2) Owner / platform-admin account protection + privileged-role assignment block.
        if ($isWrite && $this->touchesAdminUsers($path)) {
            // A bulk delete addresses "5,1" - every id in the segment is a
            // target, so a protected account cannot ride in behind an ordinary one.
            foreach ($this->trailingIds($path) as $targetId) {
                $target = Admin::find($targetId);
                if ($target && (int) $user->id !== (int) $target->id && $this->isProtectedAccount($target)) {
                    $this->deny($request, __('You are not allowed to modify a platform admin account.'));
                }
            }
            if ($this->containsSuperRole((array) $request->input('roles', []))) {
                $this->deny($request, __('You cannot assign a platform admin role.'));
            }
        }

        // 3) View-only enforcement.
        if ($this->isViewOnly($user)) {
            if ($isWrite && ! in_array($path, array_merge(self::VIEWONLY_ALLOW, array_column(\App\Admin\Support\PanelSlots::all('view_only.allow'), 'path')), true)) {
                $this->deny($request, __('Read-only access.'));
            }
            if ($request->isMethod('get') && $this->isGetMutation($path)) {
                $this->deny($request, __('Read-only access.'));
            }
        }

        return $next($request);
    }

    /**
     * True for a route that reaches a controller through the vendor 'admin'
     * middleware group and nothing else -- no panel mount stack, no
     * admin.permission: argument, no portal.type boundary.
     *
     * Such a route's only authorisation is the vendor's bare 'admin.permission'
     * entry, and that entry resolves to "does this actor hold ANY permission
     * whose http_method and http_path are both empty?"
     * (Encore\Admin\Auth\Database\Permission::shouldPassThrough, line 66).
     * Nearly every seeded
     * admin_permissions row is exactly that, so the answer is yes for every
     * authenticated admin and the check grants rather than restricts.
     *
     * The empty-http_path semantics themselves are left alone on purpose. They
     * are laravel-admin's "this permission is slug-scoped, not path-scoped"
     * convention, nearly every seeded row depends on them, and the platform
     * administrator itself only clears these routes because of them: the '*'
     * row carries http_path='*', which expands to the pattern 'admin*' and
     * matches nothing outside /admin/**. Inverting the vendor default would
     * refuse existing accounts, including every owner login.
     * Narrowing here instead costs no legitimate account anything, because
     * isSuper() has already returned above.
     */
    private function isUngatedBareMount(Request $request, string $path): bool
    {
        $route = $request->route();

        if (! $route) {
            return false;
        }

        if (in_array($path, self::SELF_AUTHORIZING_BARE_MOUNTS, true)) {
            return false;
        }

        $middleware = array_filter($route->middleware(), 'is_string');

        if (! in_array('admin', $middleware, true)) {
            return false;
        }

        foreach ($middleware as $entry) {
            if (in_array($entry, self::PANEL_MOUNT_MIDDLEWARE, true)) {
                return false;
            }
            foreach (self::PANEL_MOUNT_MIDDLEWARE_PREFIXES as $prefix) {
                if (str_starts_with($entry, $prefix)) {
                    return false;
                }
            }
        }

        return true;
    }

    private function isSuper($user): bool
    {
        return method_exists($user, 'isPlatformAdmin')
            ? $user->isPlatformAdmin()
            : ($user->isAdministrator() || $user->can('*'));
    }

    /** A non-super actor holding ONLY read permissions ("browse-" / "show-") and no wildcard. */
    private function isViewOnly($user): bool
    {
        $slugs = $user->allPermissions()->pluck('slug')->filter();

        if ($slugs->isEmpty() || $slugs->contains('*')) {
            return false;
        }

        foreach ($slugs as $slug) {
            $isRead = false;
            foreach (self::READ_PREFIXES as $prefix) {
                if (str_starts_with((string) $slug, $prefix)) {
                    $isRead = true;
                    break;
                }
            }
            if (! $isRead) {
                return false; // holds a non-read capability -> a writer, not view-only
            }
        }

        return true;
    }

    private function isProtectedAccount(Admin $target): bool
    {
        return $this->isSuper($target);
    }

    /** True if any of the submitted role ids is a platform-admin role. */
    private function containsSuperRole(array $roleIds): bool
    {
        $roleIds = array_filter($roleIds);
        if (! $roleIds) {
            return false;
        }

        $superRoleIds = Cache::remember('rbac_super_role_ids', 600, function () {
            $bySlug = Role::whereIn('slug', ['admin', 'administrator', 'developer'])->pluck('id');
            $byWildcard = Role::whereHas('permissions', fn ($q) => $q->where('slug', '*'))->pluck('id');
            return $bySlug->merge($byWildcard)->unique()->values()->all();
        });

        foreach ($roleIds as $id) {
            if (in_array((int) $id, $superRoleIds, true)) {
                return true;
            }
        }

        return false;
    }

    /** Does this request change something: a write verb, a grid action, or a GET the guard knows mutates. */
    public function writes(Request $request): bool
    {
        return $this->isWrite($request) || $this->isGetMutation($this->relativePath($request));
    }

    private function isWrite(Request $request): bool
    {
        if (in_array(strtoupper($request->method()), self::WRITE_VERBS, true)) {
            return true;
        }

        // laravel-admin grid row/batch actions (incl. delete) post via _handle_action_/_action.
        return $request->has('_action') || str_contains($this->relativePath($request), '_handle_action_');
    }

    private function touchesAdminUsers(string $path): bool
    {
        foreach (self::adminUserPrefixes() as $p) {
            if ($this->pathStartsWith($path, $p)) {
                return true;
            }
        }
        return false;
    }

    private function touchesUserAccount(string $path): bool
    {
        // the user lists of the features that have one (user_account.path): a role holding delete-<something> cannot delete an account through them either
        $paths = array_merge(self::USER_ACCOUNT_PATHS, array_column(\App\Admin\Support\PanelSlots::all('user_account.path'), 'path'));
        foreach ($paths as $p) {
            if ($this->pathStartsWith($path, $p)) {
                return true;
            }
        }
        return false;
    }

    private function isGetMutation(string $path): bool
    {
        foreach (self::GET_MUTATION_MARKERS as $m) {
            if (str_contains($path, $m)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Every id of the last numeric path segment (the {id} of a resource route,
     * or laravel-admin's "5,9" bulk-delete batch). A batch whose part is not a
     * plain positive integer is refused outright - the controller would
     * otherwise coerce it to a row this guard never looked at.
     *
     * @return list<int>
     */
    private function trailingIds(string $path): array
    {
        foreach (array_reverse(explode('/', $path)) as $seg) {
            $isBatch = str_contains($seg, ',') && preg_match('/[0-9]/', $seg);

            if (!$isBatch) {
                if ($seg !== '' && ctype_digit($seg)) {
                    return [(int) $seg];
                }

                continue;
            }

            $ids = [];
            foreach (explode(',', $seg) as $part) {
                if ($part === '') {
                    continue;
                }
                if (!preg_match('/\A[1-9][0-9]*\z/', $part)) {
                    abort(404, __('not found'));
                }
                $ids[] = (int) $part;
            }

            return $ids;
        }

        return [];
    }

    private function pathStartsWith(string $path, string $prefix): bool
    {
        return $path === $prefix || str_starts_with($path, $prefix . '/');
    }

    /** Admin-relative path (route prefix stripped, no leading/trailing slash). */
    private function relativePath(Request $request): string
    {
        $prefix = trim((string) config('admin.route.prefix'), '/');

        // decodedPath(), not path(). Laravel's UriValidator matches a route
        // against rawurldecode($path), so /admin/auth/user%73/7 resolves to
        // exactly the same controller action as /admin/auth/users/7 -- while
        // $request->path() hands this guard the still-encoded string, which
        // matches none of the prefix lists below. One encoded character was
        // enough to walk past every rule here, including the portal-prefix
        // peel directly underneath.
        // decodedPath() is rawurldecode() applied once -- the same parity the
        // router uses -- so the two now see the identical string by
        // construction rather than by coincidence.
        $path = trim($request->decodedPath(), '/');

        if ($prefix !== '') {
            if ($path === $prefix) {
                return '';
            }
            if (str_starts_with($path, $prefix . '/')) {
                return substr($path, strlen($prefix) + 1);
            }
        }

        return $path;
    }
}
