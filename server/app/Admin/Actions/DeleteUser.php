<?php

namespace App\Admin\Actions;

use App\Admin\Support\HandleActionPolicy;
use App\Http\Middleware\AuthenticateWeb;
use App\Models\Admin as AdminAccount;
use Encore\Admin\Actions\RowAction;
use Illuminate\Database\Eloquent\Model;
use Encore\Admin\Facades\Admin;

class DeleteUser extends RowAction
{
    public function name(): string
    {
        return __('Delete');
    }

    /**
     * _handle_action_ takes this action's row from the request's _model/_key and
     * never passes through the controller that drew the button, so the grid's
     * own permission check and row scope do not apply here.
     */
    public function authorize($user, $model = null): bool
    {
        return $user
            && $model instanceof AdminAccount
            && AuthenticateWeb::panelOwnsType('admin', $user->type)
            && ! AuthenticateWeb::ownedByAFeature($model->type)
            && $user->can('delete-auth-users')
            && ! $this->isProtectedTarget($user, $model);
    }

    private function isProtectedTarget($user, AdminAccount $target): bool
    {
        if ($user->isAdministrator()) {
            return false;
        }

        // A platform-admin account (any role holding `*`, whatever it is called) is deletable only by a `*` holder.
        if (! $user->can('*') && $this->holdsPlatformAdminRole($target)) {
            return true;
        }

        return $target->isRole('administrator') || $target->isRole('admin') || $target->isRole('developer');
    }

    private function holdsPlatformAdminRole(AdminAccount $target): bool
    {
        // `*` granted straight to the account (admin_user_permissions) makes it a platform admin with no role involved.
        if ($target->can('*')) {
            return true;
        }

        foreach ($target->roles()->get() as $role) {
            if (HandleActionPolicy::isPlatformAdminRole($role)) {
                return true;
            }
        }

        return false;
    }

    public function handle(Model $model)
    {


        // a feature's account is deleted from the feature's own page (see AdminUserController::destroy)
        if ($model && AuthenticateWeb::ownedByAFeature($model->type)) {
            return $this->response()->error(__('This account belongs to a feature page. Delete it from there.'))->refresh();
        }

        if ($model){
            $actor = Admin::user();
            if ($model->isRole('admin') || $model->isRole('developer') || ($actor && $this->isProtectedTarget($actor, $model))){
                return $this->response()->error(__('admin cant be deleted'))->refresh();
            }
        }
        // one transaction: the features' cleanup (the event) and the BD's balances (PanelAccountObserver, on the delete) stand or fall together
        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($model) {
                event(new \App\Events\Admin\AdminUserDeleting(
                    (int) $model->id,
                    $model->roles()->get(['id', 'slug'])->map(fn ($role) => ['id' => (int) $role->id, 'slug' => (string) $role->slug])->all(),
                ));

                $model->delete();
            });
        } catch (\App\Support\Account\AccountForfeitRefused $e) {
            return $this->response()->error($e->getMessage())->refresh();
        }

        return $this->response()->success(__('Deleted successfully'))->refresh();
    }

    public function dialog()
    {
        $this->confirm(__('dashboard.chickDelete'), '', []);
    }
}
