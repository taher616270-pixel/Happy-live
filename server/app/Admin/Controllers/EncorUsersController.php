<?php

namespace App\Admin\Controllers;

use App\Helpers\Common;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use App\Enums\PermissionType;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Auth\Permission;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Cache;
use Encore\Admin\Controllers\AdminController;
use App\Traits\AdminTraits\ManagesEncorUserResource;

class EncorUsersController extends AdminController
{
    use ManagesEncorUserResource;

    public function store()
    {
        if (!Admin::user()->can('*')) {
            abort(403);
        }

        return $this->form()->store();
    }

    /**
     * Kept as its own permission slug ('update-auth-users') rather than the
     * trait's 'edit-auth-users': that slug has never existed in
     * admin_permissions (PermissionTypeSeeder only ever emits
     * browse/create/delete/edit/show for auth-users), so today only an
     * account holding the '*' wildcard can reach this route. Switching to
     * the trait's check as-is would grant it to any role holding
     * 'edit-auth-users' -- a permission widening on the screen that
     * creates/edits platform admin accounts. Left as production behaves
     * today, pending an explicit product decision.
     */
    public function update($id)
    {
        if (!Admin::user()->can('*')) {
            Permission::check('update-' . $this->permission_name);
        }

        return parent::update($id);
    }

    protected function grid()
    {
        $permission_name = $this->permission_name;

        // Identity resolved centrally: tenant preview honoured, real
        // managers pinned to their own id (no raw request/session override).
        $roleAuthId = app(\App\Contracts\AdminRecordScope::class)->resolveScopeAccountId();

        $grid = new Grid(new \App\Models\Admin());

        $grid->model()->with(['roles'])
            ->when(empty($roleAuthId), fn($q) => $q->where('type', 'employee'))
            ->whereDoesntHave('roles', function ($query) {
                $query->whereIn('slug', \App\Http\Middleware\AuthenticateWeb::ownerRoleSlugs());
            });
        if ($roleAuthId) {
            $grid->model()->where('parent_id', $roleAuthId);
        }
        \App\Admin\Support\GridSearch::over($grid, ['email', 'name'], __('Search by email or name'));
        $grid->column('id', __('ID'))->sortable();
        $grid->column('name', trans('admin.name'));
        $grid->column('email', __('Email'));
        $grid->column('roles', trans('admin.roles'))->pluck('name')->label();

        $grid->column('created_at', trans('admin.created_at'));
        $grid->column('updated_at', trans('admin.updated_at'));

        $grid->actions(function (Grid\Displayers\Actions $actions) use ($permission_name) {

            if (Admin::user()->can('*')) {
                return;
            }

            if (! Admin::user()->can('show-' . $permission_name)) {
                $actions->disableView();
            }
            if (! Admin::user()->can('edit-' . $permission_name)) {
                $actions->disableEdit();
            }
            if (! Admin::user()->can('delete-' . $permission_name)) {
                $actions->disableDelete();
            }

            if ($actions->row->isPlatformAdmin()) {
                $actions->disableDelete();
            }
        });

        if (
            ! Admin::user()->can('show-' . $permission_name) &&
            ! Admin::user()->can('edit-'   . $permission_name) &&
            ! Admin::user()->can('delete-' . $permission_name)
        ) {
            $grid->disableActions();
        }

        $grid->tools(function (Grid\Tools $tools) {
            $tools->batch(function (Grid\Tools\BatchActions $actions) {
                $actions->disableDelete();
            });
        });

        return $grid;
    }

    /**
     * Make a form builder.
     *
     * @return Form
     */
    public function form()
    {
        $userModel = config('admin.database.users_model');
        $permissionModel = config('admin.database.permissions_model');
        $roleModel = config('admin.database.roles_model');

        $form = new Form(new $userModel());
        if (request()->is('*edit*')) {
            $form->tools(function (Form\Tools $tools) {
                $tools->disableDelete();
            });
        }

        $form->display('id', __('ID'));

        \App\Admin\Fields\AccountEmail::add($form);

        $form->text('name', __('Display name'))->help(__('The name shown on the panel, in the logs and next to what this person did.'))->rules('required|string|max:255');
        $form->image('avatar', trans('admin.avatar'));
        $form->password('password', trans('admin.password'))->blankOnEdit()->rules('required|confirmed|nullable|min:8');
        $form->password('password_confirmation', trans('admin.password_confirmation'))->blankOnEdit()->rules('required');

        $form->ignore(['password_confirmation']);

        // Roles only — never accounts. the features' hidden roles are containers
        // (hidden portal slugs), everything else (staff roles + the
        // protected portal roles) is assignable. Names go through __()
        // so the entity-named roles render localized — guarded: a role named
        // after a translation GROUP (e.g. "admin") makes __() return the whole
        // group array, which fatals encore's option render.
        $form->multipleSelect('roles', trans('admin.roles'))->options(
            $roleModel::where('type', 'admin')
                ->whereNotIn('slug', \App\Admin\Support\PortalRoles::hiddenSlugs())
                ->get()
                ->mapWithKeys(function ($role) {
                    $label = __($role->name);
                    return [$role->id => is_string($label) ? $label : $role->name];
                })
        );

        // Hook: children append fields that belong logically NEXT TO the roles
        // select (portal binding, app user link) before the meta displays.
        $this->afterRolesFields($form);

        $form->display('created_at', trans('admin.created_at'));
        $form->display('updated_at', trans('admin.updated_at'));
        // Panel staff carry type='employee' so they can sign in through /admin.
        $form->hidden('type')->default('employee');
        $form->saving(function (Form $form) {
            if ($form->password && $form->model()->password != $form->password) {
                $form->password = Hash::make($form->password);
            }
        });

        $form->saved(function (Form $form) {
            // Clear permissions cache for this user (important for Octane)
            if ($form->model()->id) {
                Cache::forget('admin_user_permissions_' . $form->model()->id);
            }
        });

        return $form;
    }

    protected function afterRolesFields(Form $form): void
    {
        // no-op by default — AdminUserController adds the portal binding here.
    }
}