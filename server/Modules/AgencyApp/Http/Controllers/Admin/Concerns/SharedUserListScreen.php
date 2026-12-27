<?php

namespace Modules\AgencyApp\Http\Controllers\Admin\Concerns;

use Carbon\Carbon;
use App\Models\User;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use App\Helpers\Common;
use Encore\Admin\Layout\Row;
use Illuminate\Http\Request;
use Encore\Admin\Widgets\Box;
use Encore\Admin\Widgets\Tab;
use App\Admin\Presenters\UserPresenter;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Widgets\Table;
use App\Admin\Widgets\Table as TableWidget;
use Illuminate\Validation\Rule;
use Encore\Admin\Layout\Content;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Session;
use Encore\Admin\Auth\Permission;

/**
 * The methods the platform admin's two user lists have in common, once: /admin/free-users (FreeUserController) and /admin/family-users
 * (UserFamilyController) were copies of each other for the store/edit/create/update permission gates, the action box, the user form, the
 * charge, rooms-top and salary actions, the vip list and the invite-code request. The form is the base's own fields; everything else on it is a
 * feature's, drawn in the UserFormFields place ('shared-users'). What differs stays in the two classes: the grid itself, the
 * index page, and the show page.
 *
 * The class uses it declares `$permission_name` and `$title`.
 */
trait SharedUserListScreen
{
    public function store()
    {
        Permission::check('create-' . $this->permission_name);

        return parent::store();
    }

    public function __construct()
    {
        $this->title = 'Users';
    }

    public function edit($id, Content $content)
    {
        return parent::edit($id, $content
            ->title(__($this->title))
            ->body($this->form()->edit($id)));
    }

    public function create(Content $content)
    {
        return parent::create($content
            ->title(__($this->title))
            ->body($this->form()));
    }

    public function update($id)
    {

        unset(request()['level']);
        unset(request()['worth']);

        return $this->form()->update($id);
    }

    /**
     * Make a form builder.
     *
     * @return Form
     */
    protected function form()
    {
        $form = new Form(new User());

        $form->display('id', __('id'));
        $form->text('name', __('Name'));
        $form->email('email', __('Email'))->attribute('onfocus', "this.removeAttribute('readonly');")->attribute('readonly');
        $form->password('password', __('Password'))->attribute('onfocus', "this.removeAttribute('readonly');")->attribute('readonly')->creationRules('required');
        $form->switch('status', __('block status'))->options(\Modules\AgencyApp\Support\SwitchStates::passStop());
        // the fields the installed features add to this form (the charge switch, the coin balance, the levels, the user type ... each is its feature's)
        app(\App\Admin\Support\UserFormFields::class)->apply($form, 'shared-users');

        return $form;
    }

}
