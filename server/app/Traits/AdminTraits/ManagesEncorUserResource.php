<?php

namespace App\Traits\AdminTraits;

use Encore\Admin\Actions\Response;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Form;
use Encore\Admin\Layout\Content;
use Encore\Admin\Show;

/**
 * The permission-gated CRUD wrapper, grid/show action toggling and detail
 * builder of the "manage my delegated sub-accounts" screen each portal exposes at
 * auth-users - used by ONE class now, App\Admin\Controllers\Screens\PortalEncorUsersController
 * Whose grid() and form() answer the per-portal differences (the type of a
 * sub account, the role options query, the area column stamp of a root account) from the portalKey of the
 * scoped portal's sub-accounts alias (the features' own controllers).
 */
trait ManagesEncorUserResource
{
    use PinsServerAssignedColumns;

    public $permission_name;
    public $hiddenColumns;

    protected $response;
    public function response()
    {
        if (is_null($this->response)) {
            $this->response = new Response();
        }

        // an action's answer is the kit toast, a dialog's too (no SweetAlert box in the panel)
        $this->response->toastr();

        return $this->response;
    }

    public function index(Content $content)
    {
        if (!Admin::user()->can('*')) {
            Permission::check('browse-' . $this->permission_name);
        }
        return parent::index($content);
    }

    public function create(Content $content)
    {
        if (!Admin::user()->can('*')) {
            Permission::check('create-' . $this->permission_name);
        }

        return parent::create($content);
    }

    /**
     * This trait gated index/create/show/edit/update/destroy but
     * never declared store(), so the POST that actually creates an admin
     * account fell straight through to
     * Encore\Admin\Controllers\HasResourceActions::store() - a bare
     * `return $this->form()->store();` with no check
     * (ReflectionMethod::getFileName() on both portal sub-accounts controllers
     * resolved there). create() above gated only the GET that renders the
     * form, so the screen looked protected while the write was not.
     *
     * The platform-wide net does not reach here either: EnforceResourcePermission
     * does gate 'store' => 'create-', but it is attached in
     * MainController::getMiddleware() and returns early on
     * `! $controller instanceof MainController` - and this whole tree is
     * PortalEncorUsersController extends Encore\Admin\Controllers\AdminController,
     * not MainController. Confirmed absent from the live stack of
     * POST <panel>/auth-users in `php artisan route:list`.
     *
     * app/Admin/Controllers/EncorUsersController (the platform's own screen) declares its own, stricter
     * (super-only) store(); a method on the class beats a trait method, so
     * that portal is unaffected by this one.
     */
    public function store()
    {
        if (!Admin::user()->can('*')) {
            Permission::check('create-' . $this->permission_name);
        }

        return parent::store();
    }

    public function update($id)
    {
        if (!Admin::user()->can('*')) {
            Permission::check('edit-' . $this->permission_name);
        }

        return parent::update($id);
    }

    /**
     * pinTenancyOnSave() used to live here in full. It moved to
     * App\Traits\AdminTraits\PinsServerAssignedColumns,
     * unchanged, because the hidden()->default() root cause its doc block
     * describes was measured at 20+ form sites across the portals - not just
     * these two sub-account screens. The `use` above is the only difference
     * to this file; both callers still reach it as $this->pinTenancyOnSave().
     */

    public function show($id, Content $content)
    {
        if (!Admin::user()->can('*')) {
            Permission::check('browse-' . $this->permission_name);
        }

        return parent::show($id, $content);
    }

    public function edit($id, Content $content)
    {
        if (!Admin::user()->can('*')) {
            Permission::check('edit-' . $this->permission_name);
        }

        return parent::edit($id, $content);
    }

    public function destroy($id)
    {
        if (!Admin::user()->can('*')) {
            Permission::check('delete-' . $this->permission_name);
        }

        return parent::destroy($id);
    }

    public function extendGrid($grid)
    {
        $permission_name = $this->permission_name;

        if (!Admin::user()->can('*')) {
            if (! Admin::user()->can('edit-' . $permission_name)) {
                $grid->hiddenColumns = $this->hiddenColumns;
            }
            if (! Admin::user()->can('delete-' . $permission_name)) {
                $grid->disableRowSelector();
            }
            if (! Admin::user()->can('create-' . $permission_name)) {
                $grid->disableCreateButton();
            }
            $grid->actions(
                function ($actions) use ($permission_name) {

                    // The roles with this permission will not able to see the delete button in actions column.
                    if (! Admin::user()->can('delete-' . $permission_name)) {
                        $actions->disableDelete();
                    }
                    if (! Admin::user()->can('edit-' . $permission_name)) {
                        $actions->disableEdit();
                    }
                    if (! Admin::user()->can('browse-' . $permission_name)) {
                        $actions->disableView();
                    }
                }
            );
            if (! Admin::user()->can('edit-' . $permission_name) && ! Admin::user()->can('delete-' . $permission_name) && ! Admin::user()->can('create-' . $permission_name)) {
                $grid->disableActions();
            }
        }



        $grid->export(function ($export) use ($grid) {

            $export->filename($this->permission_name . '.csv');
            if ($this->hiddenColumns == null) {
                $export->except([]);
            } else {
                $export->except($this->hiddenColumns);
            }

            $export->originalValue($grid->columnNames);
        });
    }


    public function extendShow($show)
    {
        if (!Admin::user()->can('*')) {
            $show->panel()
                ->tools(
                    function ($tools) {
                        $tools->disableEdit();
                        $tools->disableList();
                        $tools->disableDelete();
                    }
                );
        }
    }

    protected function title()
    {
        return trans('admin.administrator');
    }

    /**
     * Make a show builder.
     *
     * @param mixed $id
     *
     * @return Show
     */
    protected function detail($id)
    {
        $userModel = config('admin.database.users_model');

        $show = new Show($userModel::findOrFail($id));

        $show->panel()
            ->tools(function ($tools) {
                $tools->disableEdit();
                $tools->disableDelete();
            });

        $show->field('id', __('ID'));
        $show->field('name', trans('admin.name'));
        $show->field('email', __('Email'));
        $show->field('roles', trans('admin.roles'))->as(function ($roles) {
            return $roles->pluck('name');
        })->label();
        $show->field('permissions', trans('admin.permissions'))->as(function ($permission) {
            return $permission->pluck('name');
        })->label();
        $show->field('created_at', trans('admin.created_at'));
        $show->field('updated_at', trans('admin.updated_at'));

        return $show;
    }
}
