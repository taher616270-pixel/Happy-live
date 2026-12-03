<?php

namespace App\Admin\Controllers;

use App\Http\Middleware\EnforceResourcePermission;
use App\Support\Routing\ResourceDeleteGuards;
use Encore\Admin\Actions\Response;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Controllers\AdminController;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;
use Encore\Admin\Form;

class MainController extends AdminController
{
    public $permission_name;

    public $hiddenColumns;

    protected $response;

    /**
     * Resource actions this controller deliberately keeps outside
     * EnforceResourcePermission, because its gate is modelled elsewhere.
     *
     * Only reason to add an entry: the action is already gated by a different,
     * stricter mechanism, and the slug this middleware would derive does not
     * exist on purpose. Document the reason on the controller itself.
     */
    protected $skipResourceGuard = [];

    public function skipsResourceGuard(string $action): bool
    {
        return in_array($action, $this->skipResourceGuard, true);
    }

    /**
     * Attach the resource write guard to every controller in this subtree.
     *
     * This override - not __construct() - is the attachment point on purpose:
     * MainController has no constructor, and all 41 subclasses that declare one
     * do so without calling parent::__construct(). Registering in a constructor
     * would silently skip UserController, AdminUserController
     * and 38 others while every test still went green. Nothing in the subtree
     * overrides getMiddleware(), so it is a genuine choke point.
     *
     * parent::getMiddleware() is preserved so a child that registered its own
     * middleware in its constructor (e.g. a feature's resource controller) keeps it.
     *
     * The delete guards features register (ResourceDeleteGuards, e.g. a
     * reward guard) ride the same attachment point for the same
     * reason: a per-controller check inside destroy() repeats the exact
     * trait-flattening trap EnforceResourcePermission was built to close (see
     * its own docblock) - four controllers (all of them feature controllers,
     * none of them in the base) all
     * `use HasResourceActions;`, which shadows an inherited destroy() the
     * same way it shadowed Permission::check() before this middleware
     * existed.
     */
    public function getMiddleware()
    {
        $deleteGuards = array_map(
            fn (string $guard) => ['middleware' => $guard, 'options' => ['only' => ['destroy']]],
            ResourceDeleteGuards::for($this)
        );

        return array_merge(parent::getMiddleware(), [
            [
                'middleware' => EnforceResourcePermission::class,
                'options'    => ['only' => array_keys(EnforceResourcePermission::ACTION_PERMISSIONS)],
            ],
        ], $deleteGuards);
    }

    public function response()
    {
        if (is_null($this->response)) {
            $this->response = new Response();
        }

        // an action's answer is the kit toast, a dialog's too (no SweetAlert box in the panel)
        $this->response->toastr();

        return $this->response;
    }

    /**
     * Controllers that override an action and call parent:: with prepared
     * content must keep their exact behavior, so defaults are only built
     * when the action is NOT overridden by the child class.
     */
    protected function actionOverridden(string $method): bool
    {
        return (new \ReflectionMethod($this, $method))->getDeclaringClass()->getName() !== self::class;
    }

    public function index(Content $content)
    {
        try {
            Permission::check('browse-' . $this->permission_name);
        } catch (\Exception $e) {
            \Log::error('Permission denied for user ' . auth()->id() . ' on ' . $this->permission_name);
            abort(403, __('Unauthorized access'));
        }

        if ($this->actionOverridden('index') || !method_exists($this, 'grid')) {
            return $content;
        }

        return $content
            ->title($this->title())
            ->description($this->description['index'] ?? trans('admin.list'))
            ->body($this->grid());
    }

    public function create(Content $content)
    {
        Permission::check('create-' . $this->permission_name);

        if ($this->actionOverridden('create') || !method_exists($this, 'form')) {
            return $content;
        }

        return $content
            ->title($this->title())
            ->description($this->description['create'] ?? trans('admin.create'))
            ->body($this->form());
    }

    public function update($id)
    {
        Permission::check('edit-' . $this->permission_name);

        return parent::update($id);
    }

    public function show($id, Content $content)
    {
        Permission::check('show-' . $this->permission_name);

        if ($this->actionOverridden('show') || !method_exists($this, 'detail')) {
            return $content;
        }

        return $content
            ->title($this->title())
            ->description($this->description['show'] ?? trans('admin.show'))
            ->body($this->detail($id));
    }

    public function edit($id, Content $content)
    {
        Permission::check('edit-' . $this->permission_name);

        if ($this->actionOverridden('edit') || !method_exists($this, 'form')) {
            return $content;
        }

        return $content
            ->title($this->title())
            ->description($this->description['edit'] ?? trans('admin.edit'))
            ->body($this->form()->edit($id));
    }

    public function destroy($id)
    {
        Permission::check('delete-' . $this->permission_name);

        return parent::destroy($id);
    }

    public function extendGrid($grid)
    {
        $keepsSelector = false;
        foreach (array_column(\App\Admin\Support\PanelSlots::all('grid.row_selector'), 'path') as $selectorPath) {
            if (request()->is('admin/' . $selectorPath)) {
                $keepsSelector = true;
            }
        }
        if (! $keepsSelector) $grid->disableRowSelector();
        
        $permission_name = $this->permission_name;

        if (!Admin::user()->can('*')) {
            if (!Admin::user()->can('edit-' . $permission_name) && !Admin::user()->can('update-' . $permission_name)) {
                $grid->hiddenColumns = is_array($this->hiddenColumns) ? $this->hiddenColumns : [];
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
                    if (! Admin::user()->can('show-' . $permission_name)) {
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

    protected function disableFormTools(Form $form)
    {
        if (request()->is('*edit*')) {
            $form->tools(function (Form\Tools $tools) {
                $tools->disableDelete();
            });
        }
    }
}
