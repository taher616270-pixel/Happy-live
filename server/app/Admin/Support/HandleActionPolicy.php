<?php

namespace App\Admin\Support;

use App\Http\Middleware\AuthenticateWeb;
use App\Models\Admin;
use Closure;
use Encore\Admin\Grid\Actions\Delete;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * What the panel's shared executors (_handle_action_, _handle_selectable_,
 * _handle_renderable_, _handle_form_) may run, on what, for whom.
 *
 * The vendor executors instantiate the class the request names, and for a grid action
 * resolve the row from `_model` + `_key`. Before this, any signed-in staff account
 * could run any action class on any Eloquent row it named, Encore's generic Delete
 * deleted that row without a permission check, and any panel login could render any
 * Selectable (AllUsers: every app user's id, uid, name, avatar). AdminHandleController
 * asks this class first, before a class is instantiated or a model is resolved.
 *
 * ONE SOURCE - the vendor reads its parameters with $request->get(), which prefers the
 * query string over the body. A guard reading them any other way can be shown one
 * class while the vendor runs another, so a parameter the vendor reads is refused when
 * it arrives in the bag its endpoint does not use (hasOneSource), and the guard reads
 * the rest with get() as well.
 *
 * ACTIONS - the actions the /admin screens (and the scoped screens that post to the
 * same executor) actually render, each with:
 *   models       the model class(es) of the grid it is rendered in; null for a
 *                non-grid Action, whose `_model` the vendor never reads.
 *   permissions  the slugs the rendering screens show the button for - any one is
 *                enough. An unconditionally rendered button requires the screen's
 *                edit-/delete- slug. null means the action enforces its own
 *                authorize(), which the guard test requires to exist.
 * The portals a feature registers have their own lists; the buttons another feature draws inside a portal are listed by that feature in PortalHandleActions.
 * An action nothing renders is not here - not even for a platform admin: a feature's delete action and the
 * like become reachable the day a screen renders them and they are added here.
 *
 * GENERIC DELETE (Grid\Actions\Delete) posts no screen, only a model, so the model
 * decides: DELETE_PERMISSIONS names the one screen that owns it and the request needs
 * that screen's `delete-<permission_name>`. Holding the delete slug of another screen
 * that merely lists the model (a report over another model) is not enough. Where one model
 * backs several screens split by a column (Thing.type), the entry copies each
 * grid's filter, and the row the vendor resolves from `_key` needs the slug of a
 * screen whose filter lists it - Item type 8, hidden by every grid, is nobody's. Grid\Tools\BatchDelete is not an executor action - it posts the screen's REST
 * destroy route, gated there - so it is not here. Models absent from DELETE_PERMISSIONS, and
 * PLATFORM_ADMIN_ONLY_MODELS, are deleted by platform admins only: accounts and roles
 * have dedicated guarded actions, an app user is deleted by its owner or a platform
 * administrator, and portal accounts are permanent - their "delete" is
 * vacate.
 *
 * PORTAL ACCOUNTS (scoped-portal, feature portals - any type the /admin panel does not
 * own) are scoped to their own rows, which a model name cannot express, so they never
 * get the generic delete here. AuthenticateWeb already turns them away from /admin,
 * and the scoped portals' executors do not run the generic delete at all.
 *
 * SELECTABLES / RENDERABLES / FORMS - the classes the screens hand to belongsTo()/
 * belongsToMany(), modal()/expand(), and the Widgets\Form subclasses a routed screen
 * renders, each with the permission_name of those screens; create- or edit- of any
 * one of them is enough (the picker is part of the create/edit form).
 *
 * There is no entity-portal executor: App\Classes\Entity::routes() is never called,
 * so route:list shows _handle_* only under /admin and the
 * scoped panels' own prefixes (_handle_action_ only, for the tenant ones).
 *
 * A new button on a grid means a new line in ACTIONS; a new grid, picker, modal or
 * widget form means a new line in its list. Tests\Feature\Rbac\AdminHandleActionAllowListTest
 * scans the code and fails until they are in.
 */
final class HandleActionPolicy
{
    public const ACTIONS = [
        // ---- grid row / batch actions
        \App\Admin\Actions\RestoreUserAccount::class => ['models' => [\App\Models\User::class], 'permissions' => ['restore-user-account-switch-deleted-accounts']],
        \App\Admin\Actions\SoftDeleteUserAccount::class => ['models' => [\App\Models\User::class], 'permissions' => ['delete-user-account-switch-deleted-accounts']],
        \App\Admin\Actions\DeleteRole::class => ['models' => [\Encore\Admin\Auth\Database\Role::class, \App\Models\Role::class], 'permissions' => ['delete-roles']],
        \App\Admin\Actions\DeleteUser::class => ['models' => [Admin::class], 'permissions' => null],

        // ---- non-grid actions (tool buttons, column buttons)
        \App\Admin\Actions\BanUser::class => ['models' => null, 'permissions' => ['create-bans']],
    ];

    /** Roles whose holders ARE the platform administrators (Admin::isPlatformAdmin): no one deletes them, not even a platform admin. */
    public const UNDELETABLE_ROLE_SLUGS = ['admin', 'administrator', 'developer'];

    /** Deleted through the generic Delete by platform admins only - see the class comment. */
    public const PLATFORM_ADMIN_ONLY_MODELS = [
        Admin::class,
        \App\Models\AdminUser::class,
        \App\Models\Administrator::class,
        \Encore\Admin\Auth\Database\Administrator::class,
        \App\Models\Role::class,
        \Encore\Admin\Auth\Database\Role::class,
        \App\Models\Permission::class,
        \Encore\Admin\Auth\Database\Permission::class,
        \App\Models\AdminMenu::class,
        \Encore\Admin\Auth\Database\Menu::class,
        \App\Models\User::class,
    ];

    /**
     * Grid model => permission_name of the one screen that owns it, or, for a model
     * several screens split by column filters, permission_name => the `where` filter of
     * that screen's grid ([column => ['in' => values] | ['not_in' => values]]). A row
     * no screen lists is deleted by platform admins only.
     */
    public const DELETE_PERMISSIONS = [
        \App\Models\Ban::class => 'bans',
        \App\Models\DeleteAccount::class => 'delete-account-details',
        \App\Models\Language::class => 'language',
        // a mandatory template of the base is refused by the model itself (NotificationTemplate::booted), whoever holds the permission
        \App\Models\NotificationTemplate::class => 'notification',
        \App\Models\Page::class => 'page',
        // A report screen is browse-only (PermissionTypeSeeder excludes
        // 'delete' from its types), so no delete permission of it is
        // ever seeded - registering it here (rather than leaving it absent,
        // which the class comment reserves for platform-admin-only models)
        // both documents the owning screen and, since $actor->can() can never
        // be true for a slug nobody can hold, keeps the generic delete closed
        // to ordinary staff exactly like the screen itself.
        \App\Models\UserDevicesHistory::class => 'users-devices',
    ];

    /** Selectable => permission_name of every screen whose form picks with it. */
    public const SELECTABLES = [];

    /** Renderable => permission_name of every screen that opens it; no screen hands a class to modal()/expand(). */
    public const RENDERABLES = [];

    /** Widgets\Form => permission_name of every routed screen rendering it; none does. */
    public const FORMS = [];

    /*
     * The lists as the executors read them: what the BASE owns (the constants above) plus what the installed features
     * registered through HandleActionRegistry Read these, never the constants, to decide anything.
     */
    /** @return array<class-string, array{models: ?list<string>, permissions: ?list<string>}> */
    public static function actions(): array
    {
        return self::ACTIONS + HandleActionRegistry::actions();
    }

    /** @return array<class-string, list<string>> */
    public static function selectables(): array
    {
        return self::SELECTABLES + HandleActionRegistry::selectables();
    }

    /** @return array<class-string, list<string>> */
    public static function renderables(): array
    {
        return self::RENDERABLES + HandleActionRegistry::renderables();
    }

    /** @return array<class-string, list<string>> */
    public static function forms(): array
    {
        return self::FORMS + HandleActionRegistry::forms();
    }

    /** @return array<class-string, string|array> */
    public static function deletePermissions(): array
    {
        return self::DELETE_PERMISSIONS + HandleActionRegistry::deletePermissions();
    }

    /** @return list<class-string> */
    public static function neverDeletableModels(): array
    {
        return HandleActionRegistry::neverDeletableModels();
    }

    /**
     * PHP class names are case-insensitive and `findOrFail('\Modules\X')` resolves, so the request's `_model` is compared in
     * its resolved form (no leading backslash, lower case) against the registered names in the same form: a literal compare
     * would let `modules\wallet\entities\userwithdrawal` or `\Modules\...` past the lock.
     */
    private static function isNeverDeletable(string $model): bool
    {
        $wanted = strtolower(ltrim($model, '\\'));
        foreach (self::neverDeletableModels() as $locked) {
            if (strtolower(ltrim($locked, '\\')) === $wanted) {
                return true;
            }
        }

        return false;
    }

    /** @return list<class-string> */
    public static function platformOnlyModels(): array
    {
        return array_merge(self::PLATFORM_ADMIN_ONLY_MODELS, HandleActionRegistry::platformOnlyModels());
    }

    /**
     * A grid action (a RowAction, or a BatchAction such as a feature's move-group action) is run on the row(s)
     * `_model` + `_key` name. Without a `_key` the vendor's retrieveModel() answers false and
     * hands that to handle(), which is a TypeError and a 500. Decided from the CLASS
     * (GridAction, the parent rows and batches share; Encore's own Delete included), never from
     * its name, and with the vendor's own test for "no key": `! $request->get('_key')`, so '0'
     * counts as missing too. A general action (an Action that is not a GridAction) takes no row
     * and still runs without one.
     *
     * Called only with a class an allow-list already accepted, so the request cannot make
     * this autoload an arbitrary class.
     */
    public static function rowActionWithoutKey(string $actionClass, Request $request): bool
    {
        return is_subclass_of($actionClass, \Encore\Admin\Actions\GridAction::class)
            && ! $request->get('_key');
    }

    /**
     * Whether none of $names arrives in the bag the vendor must not read it from: the
     * query string of a POST executor, the body of a GET one.
     *
     * @param list<string> $names
     */
    public static function hasOneSource(Request $request, array $names): bool
    {
        $unused = in_array($request->getRealMethod(), ['GET', 'HEAD'], true) ? $request->request : $request->query;

        foreach ($names as $name) {
            if ($unused->has($name)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether every one of $names that arrives is a string or a number. `_key[]=1` or `id[]=1`
     * reaches the vendor as an array: find() returns a Collection and the action dies with a
     * TypeError (a 500) instead of a refusal.
     *
     * @param list<string> $names
     */
    public static function allScalar(Request $request, array $names): bool
    {
        foreach ($names as $name) {
            // get() is how the vendor reads (query, then body); input() is how the handlers do ($request->id), and
            // with a JSON body the two can disagree: both must be scalar.
            foreach ([$request->get($name), $request->input($name)] as $value) {
                if ($value !== null && ! is_scalar($value)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Null when allowed, otherwise the reason it is refused.
     *
     * @param string                  $action the class `_action` names
     * @param string|null             $model  the class `_model` names, if any
     * @param Closure(): (Model|false) $row    the row the vendor will resolve from `_model` + `_key`
     */
    public static function refusal(Admin $actor, string $action, ?string $model, Closure $row): ?string
    {
        if ($action === Delete::class) {
            return self::refusalForGenericDelete($actor, $model, $row);
        }

        if (! array_key_exists($action, self::actions())) {
            return 'action is not rendered by any screen of this panel';
        }

        ['models' => $models, 'permissions' => $permissions] = self::actions()[$action];

        if ($models !== null && ! in_array($model, $models, true)) {
            return 'action is not rendered on that model';
        }

        // `permissions => null` hands the whole decision to the action: a class with no authorize() of its own is allowed by the vendor
        // for any signed-in admin, so it is refused here, for a platform admin too (read when asked, never at boot: a client's panel starts).
        if ($permissions === null && ! self::authorizesItself($action)) {
            return 'action registered without permissions must authorize itself';
        }

        if ($action === \App\Admin\Actions\DeleteRole::class) {
            $role = $row();

            if (! $role instanceof Model || self::isPlatformAdminRole($role)) {
                return 'the platform administrator roles cannot be deleted';
            }
        }

        if ($permissions === null || $actor->isPlatformAdmin()) {
            return null;
        }

        foreach ($permissions as $slug) {
            if ($actor->can($slug)) {
                return null;
            }
        }

        return 'missing the permission the screen shows this action for';
    }

    /** The class (or a parent of the app's own) defines authorize(); the vendor's classes define none, so a class that only inherits from them does not. */
    public static function authorizesItself(string $class): bool
    {
        if (! class_exists($class) || ! method_exists($class, 'authorize')) {
            return false;
        }

        return ! str_starts_with((new \ReflectionMethod($class, 'authorize'))->getDeclaringClass()->getName(), 'Encore\\');
    }

    /**
     * For a SELECTABLES / RENDERABLES / FORMS class: null when allowed, otherwise the
     * reason it is refused.
     *
     * @param array<class-string, list<string>> $allowList
     */
    public static function refusalForScreenClass(Admin $actor, array $allowList, string $class): ?string
    {
        if (! array_key_exists($class, $allowList)) {
            return 'not rendered by any screen of this panel';
        }

        if ($actor->isPlatformAdmin()) {
            return null;
        }

        foreach ($allowList[$class] as $permissionName) {
            if ($actor->can('create-' . $permissionName) || $actor->can('edit-' . $permissionName)) {
                return null;
            }
        }

        return 'missing the create/edit permission of a screen rendering it';
    }

    /** The role is one of the platform-administrator roles (by slug, or by granting `*`): never deletable, by any route. */
    public static function isPlatformAdminRole(Model $role): bool
    {
        return in_array(strtolower(trim((string) $role->getAttribute('slug'))), self::UNDELETABLE_ROLE_SLUGS, true)
            || self::roleHoldsWildcard($role);
    }

    /**
     * The REST delete routes (RoleControllerNew::destroy, a portal role screen's destroy) call this with every role of
     * the batch before any reward is revoked: one of the platform-administrator roles in it refuses the whole batch.
     *
     * @param iterable<Model> $roles
     */
    public static function refuseDeletingPlatformAdminRoles(iterable $roles): void
    {
        foreach ($roles as $role) {
            if (self::isPlatformAdminRole($role)) {
                abort(403, __('admin.deny'));
            }
        }
    }

    /** A role granting `*` makes its holders platform admins (Admin::isPlatformAdmin), whatever its slug. */
    private static function roleHoldsWildcard(Model $role): bool
    {
        return \Illuminate\Support\Facades\DB::table(config('admin.database.role_permissions_table', 'admin_role_permissions') . ' as rp')
            ->join(config('admin.database.permissions_table', 'admin_permissions') . ' as p', 'p.id', '=', 'rp.permission_id')
            ->where('rp.role_id', $role->getKey())
            ->where('p.slug', '*')
            ->exists();
    }

    private static function refusalForGenericDelete(Admin $actor, ?string $model, Closure $row): ?string
    {
        if ($model !== null && self::isNeverDeletable($model)) {
            return 'this model holds money: it is settled, never deleted, by any admin';
        }

        if ($actor->isPlatformAdmin()) {
            return null;
        }

        if (! AuthenticateWeb::panelOwnsType('admin', $actor->type)) {
            return 'tenant accounts are scoped to rows a model name cannot express';
        }

        $owner = self::deletePermissions()[$model ?? ''] ?? null;

        if ($owner === null || in_array($model, self::platformOnlyModels(), true)) {
            return 'this model is deleted by platform admins only';
        }

        if (is_string($owner)) {
            return $actor->can('delete-' . $owner) ? null : 'missing the delete permission of the screen that owns this model';
        }

        $resolved = $row();

        if (! $resolved instanceof Model) {
            return 'no row to delete';
        }

        foreach ($owner as $permissionName => $filter) {
            if (self::gridLists($filter, $resolved) && $actor->can('delete-' . $permissionName)) {
                return null;
            }
        }

        return 'missing the delete permission of a screen that lists this row';
    }

    /**
     * Whether a grid filtered by $filter lists $row. Like the SQL it mirrors, a NULL
     * column matches neither `in` nor `not_in`.
     *
     * @param array<string, array{in?: list<int|string>, not_in?: list<int|string>}> $filter
     */
    private static function gridLists(array $filter, Model $row): bool
    {
        foreach ($filter as $column => $condition) {
            $value = $row->getAttribute($column);

            if ($value === null) {
                return false;
            }

            $value = (string) $value;

            if (isset($condition['in']) && ! in_array($value, array_map('strval', $condition['in']), true)) {
                return false;
            }

            if (isset($condition['not_in']) && in_array($value, array_map('strval', $condition['not_in']), true)) {
                return false;
            }
        }

        return true;
    }
}
