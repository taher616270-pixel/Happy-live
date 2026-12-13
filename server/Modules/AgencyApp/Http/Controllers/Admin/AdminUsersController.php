<?php

namespace Modules\AgencyApp\Http\Controllers\Admin;

use Encore\Admin\Auth\Permission;
use Modules\AgencyApp\Actions\KickOfAgencyAction;
use App\Models\User;
use Modules\AgencyApp\Entities\Agency;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Show;
use App\Helpers\Common;
use App\Models\AdminUser;
use Encore\Admin\Layout\Content;
use Illuminate\Support\Facades\Hash;
use App\Admin\Controllers\MainController;

class AdminUsersController extends MainController
{

    public function store()
    {
        Permission::check('create-' . $this->permission_name);

        return parent::store();
    }
    public $permission_name = 'admin-users';

    public function show($id, Content $content)
    {

        return parent::show($id, $content->title(trans('admins'))->row("<h3>" . __('Agencies') . "</h3>")->row(function ($row) use ($id) {
            $row->column(12, $this->agencies($id));
        }));
    }

    public function show2($id, Agency $agency, Content $content)
    {
        return parent::show($id, $content->title(trans('admins'))->row("<h3>" . e(__('Users Agencies in') . ' ' . $agency->name) . "</h3>")->row(function ($row) use ($id, $agency) {
            $row->column(12, $this->usersGrid($agency));
        }));
    }
    /**
     * Title for current resource.
     *
     * @var string
     */
    /**
     * Index interface.
     *
     * @param Content $content
     * @return Content
     */
    public function index(Content $content)
    {
        return parent::index($content
            ->title(trans('Managers'))
            ->body($this->grid()));
    }

    /**
     * Edit interface.
     *
     * @param mixed $id
     * @param Content $content
     * @return Content
     */
    public function edit($id, Content $content)
    {
        return parent::edit($id, $content
            ->title(trans('admins'))
            ->body($this->form()->edit($id)));
    }

    /**
     * Create interface.
     *
     * @param Content $content
     * @return Content
     */
    public function create(Content $content)
    {
        return parent::create($content
            ->title(trans('admins'))
            ->body($this->form()));
    }

    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {
        $grid = new Grid(new AdminUser());
        $grid->model()
            ->whereHas('roles', fn($q) => $q->where('slug', 'like', '%_genc%_anager%'))
            ->where('app_id', '!=', 0)->with(['user' => fn($q) => $q->with('profile')->withCount('agencies')]);

        $grid->column('id', __('Id'));

        $grid->column('user.name', __('User'))->display(function () {
            $defaultImage = asset("images/businessman-icon.jpg");
            $url = getImagePath(\App\Support\Avatar::of($this->user)) ?? $defaultImage;

            if (!isImageExists($url)) {
                $url = $defaultImage;
            }

            return \Modules\AgencyApp\Admin\Support\GridCells::person($this->user?->name, 'UID: ' . $this->user?->uid, '/admin/users/' . $this->user_id, $url);
        });

        $grid->column('user.agencies_count', __('Agency Count'))->display(function () {
            return $this->user?->agencies_count ?? 0;
        });

        $grid->actions(function (Grid\Displayers\Actions $actions) {
            // Disable the "View" action
            // $actions->disableEdit(); // Disable the "Edit" action
            $actions->disableDelete();
            $actions->disableEdit();
        });

        return $grid;
    }

    /**
     * Make a show builder.
     *
     * @param mixed $id
     * @return Show
     */
    protected function detail($id)
    {
        $show = new Show(AdminUser::findOrFail($id));

        $this->extendShow($show);

        return $show;
    }

    /**
     * Make a form builder.
     *
     * @return Form
     */
    protected function form()
    {
        $userModel = config('admin.database.users_model');
        $permissionModel = config('admin.database.permissions_model');
        $roleModel = config('admin.database.roles_model');

        $form = new Form(new $userModel());

        //$form->display('id', 'ID');
        \App\Admin\Fields\AccountEmail::add($form);

        $form->text('name', trans('admin.name'))->rules('required');
        $form->image('avatar', trans('admin.avatar'));
        $form->password('password', trans('admin.password'))->rules('required|confirmed|nullable|min:8');
        $form->password('password_confirmation', trans('admin.password_confirmation'))->rules('required')
            ->default(function ($form) {
                return $form->model()->password;
            });

        $form->ignore(['password_confirmation']);

        //$form->multipleSelect('roles', trans('admin.roles'))->options($roleModel::all()->pluck('name', 'id'));
        //$form->multipleSelect('permissions', trans('admin.permissions'))->options($permissionModel::all()->pluck('name', 'id'));
        $form->display('created_at', trans('admin.created_at'));
        $form->display('updated_at', trans('admin.updated_at'));

        $form->select('app_id', __('user'))->options('/api/search/users2')->ajax('/api/search/users2', 'id', 'name')->creationRules('nullable|unique:admin_users,app_id');

        $form->saving(function (Form $form) {
            if ($form->password && $form->model()->password != $form->password) {
                $form->password = Hash::make($form->password);
            }
            // the seat holder only when the id is canonical: an alias ('0971911') must not flag the real user of 971911
            if ($holder = \App\Support\LinkedAppUser::of(request()->input('app_id'))) {
                User::where('id', $holder->id)->update([
                    'is_manger' => true,
                ]);
            }
            $form->Agency_manger = true;
        });
        $form->saved(function (Form $form) {
            $form->model()->roles()->attach(['role_id' => 13, 'user_id' => $form->model()->getAttribute('id')]);
            \App\Models\Admin::forgetCachedPermissionsFor($form->model()->getAttribute('id'));
        });

        return $form;
    }

    /**
     * The agencies this manager account holds, which since #100 means the
     * agencies owned by the app user behind it: agency_manger_id mirrors
     * app_owner_id (Modules\AgencyApp\Traits\AgencyManagerMirrorsOwner,
     * chk_agencies_manager_is_owner).
     *
     * admin_users.app_id is a NULLABLE varchar, and a manager row whose app
     * user was never linked carries NULL. Passed straight to where(), that
     * became `agency_manger_id IS NULL` - the condition every ownerless agency
     * satisfies - so an unlinked panel row was shown the whole ownerless
     * estate as if it ran it. No match is the only correct answer: an account
     * bound to no app user owns nothing.
     */
    protected function agencies($id)
    {
        $AdmenUser = AdminUser::find($id);
        $appId = (int) ($AdmenUser->app_id ?? 0);

        $grid = new Grid(new Agency());
        $grid->id(__('ID'));
        $grid->model()->with('owner')->withCount('members');

        if ($appId > 0) {
            $grid->model()->whereNotNull('agency_manger_id')->where('agency_manger_id', $appId);
        } else {
            $grid->model()->whereRaw('1 = 0');
        }
        $grid->column('app_owner_id', trans('owner id'))->modal('owner info', function ($model) {
            return \Modules\Wallet\Support\ActorShow::getusersShow($model->app_owner_id);
        });
        $grid->column('name', trans('name'));
        $grid->column('notice', trans('notice'));
        $grid->column('owner.name', trans('owner'));
        $grid->column('phone', trans('phone'));
        $grid->column('img', trans('img'))->image('', 30);
        $grid->column('members_count', trans('Users Count'));

        $grid->actions(function (Grid\Displayers\Actions $actions) {
            // Disable the "View" action
            // $actions->disableEdit(); // Disable the "Edit" action
            $actions->disableDelete();
            $actions->disableEdit();
        });
        $grid->disableCreateButton();

        return $grid;
    }

    protected function usersGrid($agency)
    {
        if (gettype($agency) == 'string') {
            $agency = Agency::find($agency);
        }

        $grid = new Grid(new User());
        $grid->model()->where('agency_id', $agency->id);
        $grid->id(__('ID'));

        $grid->column('name', trans('name'));
        $grid->column('uid', trans('uid'));
        $grid->column('salary', trans('earnings'));
        $grid->column('monthly_diamond_received', trans('monthly diamond'));

        $grid->actions(function ($actions) use ($agency) {
            $model = $actions->row;

            // Disable the "View" action
            // $actions->disableEdit(); // Disable the "Edit" action
            $actions->disableDelete();
            $actions->disableEdit();
            $actions->disableView();
            if ($model->agency_id >= 1 && $model->id != $agency->app_owner_id) {
                $actions->add(new KickOfAgencyAction());
            }
        });

        $grid->disableCreateButton();

        return $grid;
    }
}
