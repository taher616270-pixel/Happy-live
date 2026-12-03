<?php

namespace App\Traits\AdminTraits;

use App\Models\Admin;
use Encore\Admin\Layout\Content;

/**
 * The construction and ownership-gated edit/show boilerplate of the "delegated
 * sub-admin" screen each portal exposes at auth-users, used by ONE class,
 * App\Admin\Controllers\Screens\PortalSubAccountsController (portal sub-accounts),
 * one level up from PortalEncorUsersController, which owns the grid
 * and the form. The writes (store / update / destroy) are
 * ManagesPortalSubAccounts; they and edit()/show() here judge a record by the
 * SAME scopeRootId() / subAdminType() hooks, which the screen answers from
 * PortalScope and its portalKey.
 *
 * scopeRootId() stays abstract for the same reason permissionType() is
 * abstract on the portal role screens: it IS the scope predicate, not boilerplate
 * around it.
 */
trait ManagesAdminUserResource
{
    public function __construct()
    {
        $this->model = new Admin();
    }

    /**
     * The admin_users id this portal's delegated sub-admins are scoped under:
     * the acting account's own id for a top-level (tenant) account,
     * or its parent's id for a sub-account managing on that account's behalf.
     *
     * TypeErrors instead of fails closed when this is null: the "positive"
     * case is a top-level account (parent_id irrelevant) or a sub-account with
     * a real parent_id, and PHP's `int` return type would throw a TypeError
     * (a 500) rather than refuse cleanly for the one case that produces null
     * -- a sub-account whose own parent_id is somehow null.
     * Implementations must return null in that case instead of coercing it.
     */
    abstract protected function scopeRootId(): ?int;

    /**
     * The admin_users.type value this portal's delegated sub-admins carry
     * (the panels' sub-account types). authorizeSubAdminForPortal()
     * and update()/destroy() filtered only by parent_id, and parent_id is not
     * a scoping boundary by itself -- a root account created under another
     * account, or a portal account created under one, shares its creator's id as its
     * OWN parent_id. A sub-account type holding edit-auth-users could PUT
     * <panel>/auth-users/{a root account's id} and rewrite its password;
     * a sub-account type could do the same to a portal account. Matches the grid's own filter
     * (PortalEncorUsersController::grid()), which already had this right.
     */
    abstract protected function subAdminType(): string;

    /**
     * scopeRootId() typed at ?int (above) so a sub-account with no parent_id
     * of its own no longer TypeErrors (a 500) on every one of the
     * update()/destroy()/showSubAccount()/updateSubAccount()/profile()/
     * delete-sub-account routes that use it. This is the
     * single point that turns that null into a clean 404 instead: every
     * write-side caller must go through this, not scopeRootId() directly,
     * or a null value reaching `->where('parent_id', $scopeRoot)` would
     * become `whereNull('parent_id')` (Eloquent's null-value special case)
     * and match every OTHER top-level, parentless account instead of none.
     */
    protected function requireScopeRootId(): int
    {
        $scopeRoot = $this->scopeRootId();

        if ($scopeRoot === null) {
            abort(404, __('User not found'));
        }

        return $scopeRoot;
    }

    /**
     * update()/destroy() already scope by parent_id (a critical fix).
     * edit() and show() (the latter never overridden at all before this pass,
     * so it fell through to ManagesEncorUserResource::show() ->
     * Permission::check() only) carried no ownership check: GET
     * .../auth-users/{id}/edit rendered the full sub-admin form for ANY
     * admin_users id, and ManagesEncorUserResource::form()'s
     * password_confirmation field defaults to $form->model()->password - the
     * target's bcrypt HASH - rendered straight into the page as that field's
     * HTML value attribute. Same scope predicate as update()/destroy() and as
     * grid() (parent_id AND type AND not an owner-role mirror account). 404 rather
     * than 403 so the existence of another tenant's row is not disclosed.
     */
    protected function authorizeSubAdminForPortal($id): void
    {
        $inScope = Admin::query()
            ->where('id', $id)
            ->where('parent_id', $this->requireScopeRootId())
            ->where('type', $this->subAdminType())
            ->whereDoesntHave('roles', fn ($q) => $q->whereIn('slug', \App\Http\Middleware\AuthenticateWeb::ownerRoleSlugs()))
            ->exists();

        if (!$inScope) {
            abort(404, __('User not found'));
        }
    }

    /**
     * Everything update()/destroy() demand before writing to a delegated sub-account, for the
     * raw POST routes that skip the resource guard:
     * the edit permission (abort(403), not Permission::check()'s exit(), so it is testable and
     * cannot kill a worker), the portal's own scope (404), and never the platform account or an
     * admin/developer role.
     */
    protected function authorizeSubAccountWrite($id): void
    {
        $actor = \Encore\Admin\Facades\Admin::user();

        abort_unless($actor && ($actor->can('*') || $actor->can('edit-' . $this->permission_name)), 403, trans('admin.deny'));

        if (! is_scalar($id) || ! preg_match('/^[1-9][0-9]*$/D', (string) $id)) {
            abort(404, __('User not found'));
        }

        $this->authorizeSubAdminForPortal($id);

        $target = Admin::findOrFail($id);

        if ($target->isPlatformAdmin()) {
            abort(403, __('admin cant be edited'));
        }
    }

    /** After a real password change the account must re-authenticate everywhere. */
    protected function revokeSessionsOf(int $adminId): void
    {
        \Illuminate\Support\Facades\DB::table('admin_users')->where('id', $adminId)->update(['remember_token' => null]);
        \Illuminate\Support\Facades\DB::table('sessions')->where('user_id', $adminId)->delete();
    }

    public function edit($id, Content $content)
    {
        $this->authorizeSubAdminForPortal($id);

        return parent::edit($id, $content);
    }

    public function show($id, Content $content)
    {
        $this->authorizeSubAdminForPortal($id);

        return parent::show($id, $content);
    }
}
