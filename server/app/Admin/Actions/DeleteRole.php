<?php

namespace App\Admin\Actions;

use Encore\Admin\Actions\RowAction;
use Illuminate\Database\Eloquent\Model;
use Encore\Admin\Facades\Admin;
use App\Helpers\Common;
use App\Http\Middleware\AuthenticateWeb;
use Illuminate\Support\Str;

class DeleteRole extends RowAction
{
    use \App\Admin\Actions\Concerns\PostsToOwnPortal;

    public function name(): string
    {
        return __('Delete'); 
    }

    /**
     * _handle_action_ resolves the role from the request's _model/_key and skips
     * the controller, so a portal account could delete any role by id -- the
     * platform administrator role included. The platform panel keeps its
     * behaviour; a portal account may delete only a role it owns, of its own
     * portal type, and only with delete-roles (what a portal role screen's destroy
     * checks).
     */
    public function authorize($user, $model = null): bool
    {
        // _model is client-chosen too: anything but a role row is refused.
        if (! $user || ! $model instanceof Model || $model->getTable() !== config('admin.database.roles_table')) {
            return false;
        }

        // The platform's own roles are never deletable from here, by anyone (the base policy refuses them too).
        if (in_array(strtolower(trim((string) $model->slug)), \App\Admin\Support\HandleActionPolicy::UNDELETABLE_ROLE_SLUGS, true)) {
            return false;
        }

        // A custom role that holds the wildcard IS a platform-admin role whatever its name is called.
        if ($model->permissions()->where('slug', '*')->exists()) {
            return false;
        }

        if (AuthenticateWeb::panelOwnsType('admin', $user->type)) {
            return $user->can('*') || $user->can('delete-roles');
        }

        return $user->can('delete-roles')
            && (int) $model->admin_id === (int) \App\Services\MiscHelperService::getRoleAuthId($user->id)
            && $model->type === Str::after($user->type, 'sub_');
    }

    public function handle(Model $model)
    {
        if (\App\Admin\Support\PortalRoles::isSystem($model->slug)) {
            return $this->response()->error(__('This role is a portal system role and is managed automatically'));
        }

        // This _handle_action_ endpoint IS the delete button both role grids
        // ship (RoleControllerNew::grid() and a portal role screen's grid() both
        // disableDelete() and add(new self()) instead) — RoleControllerNew::
        // destroy() / a portal role screen's destroy() are never hit by it. Without
        // the flush here, admin_role_users loses the row but
        // HasPermissions::PERMISSION_CACHE_TTL (3600s) keeps serving the
        // deleted role's permission set to whoever held it for up to an hour.
        //
        // finally, not "after": a revoke/delete that throws halfway must not
        // leave the permission cache holding a set for a role whose grants
        // may already be partially gone.
        try {
            event(new \App\Events\Admin\AdminRoleDeleting((int) $model->id, (string) $model->slug));

            $model->delete();
        } finally {
            \App\Models\Admin::flushAllCachedPermissions();
        }

        return $this->response()->success(__('Deleted successfully'))->refresh();
    }

    public function dialog()
    {
        $this->confirm(__('dashboard.chickDelete'), '', []);
    }
}
