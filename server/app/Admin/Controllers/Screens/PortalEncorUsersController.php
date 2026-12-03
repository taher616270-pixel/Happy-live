<?php

namespace App\Admin\Controllers\Screens;

use App\Admin\Controllers\Concerns\PortalScopedWrites;
use App\Models\Admin as AdminModel;
use App\Models\User;
use App\Support\Scope\PortalScope;
use App\Support\LinkedAppUser;
use App\Traits\AdminTraits\ManagesEncorUserResource;
use Encore\Admin\Controllers\AdminController;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Illuminate\Support\Facades\Hash;

/**
 * The grid and the form of the "sub accounts" screen (auth-users) of the scoped portals: one class,
 * under PortalSubAccountsController, which adds the writes. Every portal page behaves the same, so
 * one class serves them all; what is left per portal is data - the type of a sub account, the flag its app user holds while linked, the pages its
 * login button and "created by" link point at, and the area a scoped account stamps on its sub accounts.
 *
 * The portal is a property of the CLASS (portalKey), never read from the request or the signed-in account.
 */
abstract class PortalEncorUsersController extends AdminController
{
    use ManagesEncorUserResource;
    use PortalScopedWrites;

    /** The key the owning feature registered its panel under (AuthenticateWeb::registerPortal): set by the feature's subclass. */
    protected string $portalKey;

    /** the type of the accounts this screen manages */
    abstract protected function subAccountType(): string;

    /** the type of the roles a sub account may be given: its manager's */
    abstract protected function managerType(): string;

    /** the users column set while an app user is linked to a sub account of this portal */
    abstract protected function subAccountSeatFlag(): string;

    /** the portal's own page of an account (the "created by" link), or null where the portal has none */
    protected function createdByProfileUrl(int $id): ?string
    {
        return null;
    }

    /** the URL the logout button of this portal's list goes to */
    abstract protected function portalLogoutUrl(): string;

    /** columns the portal pins on a sub account it creates, from its scope and never from the request (default: none) */
    protected function pinnedSubAccountColumns(): array
    {
        return [];
    }

    /** hidden fields the portal's form carries besides the pinned ones (default: none) */
    protected function addPortalHiddenFields($form): void
    {
    }

    protected function grid()
    {
        $permission_name = $this->permission_name;

        $grid = new Grid(new AdminModel());
        \App\Admin\Support\GridSearch::over($grid, ['email', 'name']);
        // the tree root, or a 403: a sub account with no parent used to become whereNull('parent_id') = every parentless sub account
        $authId = PortalScope::current()->pinnedRoot();
        $type = $this->subAccountType();

        $grid->model()->where(function ($q) use ($authId) {
            $q->where('parent_id', $authId);
        })
            ->with(['createdBy', 'roles'])
            ->where('type', $type)
            ->whereDoesntHave('roles', function ($query) {
                $query->whereIn('slug', \App\Http\Middleware\AuthenticateWeb::ownerRoleSlugs());
            });

        $grid->column('id', __('ID'))->sortable();
        $grid->column('name', trans('admin.name'))->sortable();
        $grid->column('email', __('Email'))->sortable();
        $grid->column('roles', trans('admin.roles'))->pluck('name')->label();

        $profileUrl = fn (int $id): ?string => $this->createdByProfileUrl($id);
        $grid->column('createdBy.name', __('created by'))->display(function () use ($profileUrl) {
            $user = $this->createdBy;
            $name = $user->name ?? '';

            if (request()->filled('_export_')) {
                return $name;
            }
            if (!$user) return "<span class='pnl-t-danger'>" . e(__('Not linked')) . "</span>";

            $id = $user->id ?? __('label_unknown');
            $path = $user->avatar ?? null;
            $defaultImage = asset("images/brand-placeholder.svg");
            $url = getImagePath($path) ?? $defaultImage;

            if (!isImageExists($url)) {
                $url = $defaultImage;
            }

            $image = handleShowImageWithTypes($this->id . '_created_by', $url, 40, 40);
            $showUrl = $profileUrl((int) $user->id);

            $name = e($name);
            $label = $showUrl === null
                ? "<span>$name</span>"
                : "<a href='{$showUrl}' class='pnl-plain-link pnl-row-c'>"
                    . "<span class='pnl-under'>$name</span></a>";

            return "
                <div class='pnl-row-c'>
                    $image
                    <div>
                       $label
                        <span class='pnl-small'><bdi dir='auto'>ID: <bdi dir='ltr'>$id</bdi></bdi></span>
                    </div>
                </div>
            ";
        });

        $grid->column('created_at', trans('admin.created_at'))->sortable();
        $grid->column('updated_at', trans('admin.updated_at'))->sortable();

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
        if (! Admin::user()->can('create-' . $permission_name)) {
            $grid->disableCreateButton();
        }
        $grid->disableExport();

        $grid->tools(function ($tools) {
            $logoutUrl = $this->portalLogoutUrl();
            $loginText = __('login');
            $loginUrl = url("/{$this->portalKey}/login");

            $jsText = fn (string $text) => json_encode(__($text));
            $tools->append(<<<HTML
                <div class="pnl-actions">
                    <a href="{$logoutUrl}" class="pnl-btn pnl-btn--danger pnl-btn--sm">
                        <i class="fa fa-sign-in"></i> {$loginText}
                    </a>
                    <button type="button" class="pnl-btn pnl-btn--primary pnl-btn--sm" onclick="copyPortalLoginUrl()">
                        <i class="fa fa-copy"></i>
                    </button>

                </div>
                <script>
                    if (typeof copyPortalLoginUrl === 'undefined') {
                        function copyPortalLoginUrl() {
                            const url = '{$loginUrl}';
                            navigator.clipboard.writeText(url).then(() => {
                                toastr.success({$jsText('Link copied successfully')});
                            }).catch(() => {
                                alert({$jsText('Could not copy the link')});
                            });
                        }
                    }
                </script>
                HTML);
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
        $roleModel = config('admin.database.roles_model');
        $authId = PortalScope::current()->pinnedRoot();   // never NULL: admin_id IS NULL roles are the platform's
        $type = $this->subAccountType();

        $form = new Form(new $userModel());
        if (request()->is('*edit*')) {
            $form->tools(function (Form\Tools $tools) {
                $tools->disableDelete();
            });
        }
        $form->hidden('parent_id')->default($authId);
        $form->hidden('created_by')->default(auth()->id());

        // The default()/value() calls on these hidden fields only seed the rendered HTML; the submitted value is what gets written.
        // Pinned server-side here - see ManagesEncorUserResource::pinTenancyOnSave(). The tree root is the server's: PortalScope on
        // create, the stored value on edit.
        $this->pinScopedColumns($form, ['parent_id' => 'root']);
        $pinned = ['created_by' => auth()->id(), 'type' => $type];
        $pinned = $pinned + $this->pinnedSubAccountColumns();
        $this->pinTenancyOnSave($form, $pinned);

        $form->display('id', __('ID'));

        \App\Admin\Fields\AccountEmail::add($form);

        $form->text('name', trans('admin.name'))->rules('required');
        $form->image('avatar', trans('admin.avatar'));
        $form->password('password', trans('admin.password'))->rules('required|confirmed|nullable|min:8');
        $form->password('password_confirmation', trans('admin.password_confirmation'))->rules('required')
            ->default(function ($form) {
                return $form->model()->password;
            });

        $form->ignore(['password_confirmation']);
        $form->hidden('type', __('Type'))->value($type);
        $this->addPortalHiddenFields($form);
        $assignableRoles = $roleModel::where('admin_id', $authId)->where('type', $this->managerType())->pluck('name', 'id');
        $assignableRoleIds = $assignableRoles->keys()->map(fn ($id) => (int) $id);
        $form->multipleSelect('roles', trans('admin.roles'))->options($assignableRoles);

        // roles is synced as posted, and the select's options were the only limit: any role id (a platform staff role, another
        // portal's) could be attached to a sub-account. Refused before anything is written.
        $form->saving(function (Form $form) use ($assignableRoleIds) {
            $requested = \App\Support\Scope\PostedRoleIds::from(request('roles'));

            if ($requested->diff($assignableRoleIds)->isNotEmpty()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['roles' => trans('admin.deny')]);
            }
        });

        $form->display('created_at', trans('admin.created_at'));
        $form->display('updated_at', trans('admin.updated_at'));

        $flag = $this->subAccountSeatFlag();
        $form->saving(function (Form $form) use ($flag) {
            if ($form->password && $form->model()->password != $form->password) {
                $form->password = Hash::make($form->password);
            }
            $isEditing = $form->isEditing();
            if ($isEditing) {
                $originalAppId = $form->model()->getOriginal('app_id');
                $newAppId = $form->input('app_id');
                if ($originalAppId != $newAppId) {
                    // only a canonical app_id names a holder (LinkedAppUser): a legacy alias row must not reach the real one
                    $OldUserAppId = LinkedAppUser::of($originalAppId);
                    if ($OldUserAppId) {
                        $OldUserAppId->{$flag} = 0;
                        $OldUserAppId->save();
                    }

                    $newUserAppId = User::find($newAppId);
                    $newUserAppId->{$flag} = 1;
                    $newUserAppId->save();
                    $form->app_id = $newAppId;
                }
            }
        });
        $form->saved(function (Form $form) use ($flag) {
            $userAppId = $form->model()->app_id;

            $userApp = LinkedAppUser::of($userAppId);
            if (isset($userApp)) {
                $userApp->{$flag} = 1;
                $userApp->save();
            }
        });

        return $form;
    }
}
