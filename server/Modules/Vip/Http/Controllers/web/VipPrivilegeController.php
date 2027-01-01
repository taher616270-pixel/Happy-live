<?php

namespace Modules\Vip\Http\Controllers\web;

use App\Admin\Controllers\MainController;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Show;
use Modules\Vip\Entities\VipPrivilege;
use Encore\Admin\Layout\Content;
use Encore\Admin\Controllers\HasResourceActions;

class VipPrivilegeController extends MainController
{
    use HasResourceActions;

    public $permission_name = 'vip-privilege';
    public $hiddenColumns = [];

    public function __construct()
    {
        // a middleware, not a call here: building the controller (route:list, route caching tools) must not 403 while the switch is closed
        $this->middleware(\Modules\Vip\Http\Middleware\CheckVipFeatureEnabled::class);
    }

    public function index(Content $content)
    {
        return parent::index(
            $content->title(trans('vip_privilege'))->body($this->grid())
        );
    }

    public function show($id, Content $content)
    {
        return parent::show(
            $id,
            $content->title(trans('vip_privilege'))->body($this->detail($id))
        );
    }

    public function edit($id, Content $content)
    {
        return parent::edit(
            $id,
            $content->title(trans('vip_privilege'))->body($this->form()->edit($id))
        );
    }

    public function create(Content $content)
    {
        return parent::create(
            $content->title(trans('vip_privilege'))->body($this->form())
        );
    }

    protected function grid()
    {
        $grid = new Grid(new VipPrivilege);
        // #735: anonymous entry (17) is postponed: not listed until it is built
        \Modules\Vip\Support\Privileges\PrivilegeKinds::sync();
        $grid->model()->whereIn('type', \Modules\Vip\Support\Privileges\PrivilegeKinds::types());

        $grid->id(__('vip::admin.ID'));

        $grid->column('name', __('name'))->display(function () {
            return app(\Modules\Vip\Contracts\VipWares::class)->typeLabel($this->type, \App\Support\I18n\Translated::of($this, 'name'));
        });

        $grid->column('title', __('title'))->display(function () {
            return \App\Support\I18n\Translated::of($this, 'title');
        });

        $grid->type(__('type'));
        $grid->img1(__('img'))->display(function ($path) {
            return \App\Admin\Support\GridImage::productPath($path, $this->id);
        });

        $grid->actions(function ($actions) {
            $actions->disableView();
        });

        $this->extendGrid($grid);
        return $grid;
    }

    protected function detail($id)
    {
        $show = new Show(VipPrivilege::findOrFail($id));
        $this->extendShow($show);
        return $show;
    }

    protected function form()
    {
        $form = new Form(new VipPrivilege);
        $this->disableFormTools($form);

        // owner 11-13: ONE name (required) and ONE title (optional), typed in the panel's default language; the other languages come from the translation page
        $form->text('name', __('name'))->rules('required');
        $form->text('title', __('title'))->rules('nullable');   // the title is optional: only the name is required

        $form->select('type', __('type'))->options($this->typeOptions())->rules('required');

        // both pictures stay required (owner 11-06: two pictures for every privilege) and the refusal names the picture
        $form->file('img1', __('active image'))->removable()->rules('required', ['required' => __('the active image is required')]);
        $form->file('img2', __('inactive image'))->removable()->rules('required', ['required' => __('the inactive image is required')]);

        return $form;
    }

    /** every registered kind, named by the store where it knows the kind as a product and by its own registration where it does not (a switch kind) */
    private function typeOptions(): array
    {
        $kinds = \Modules\Vip\Support\Privileges\PrivilegeKinds::types();
        $options = app(\Modules\Vip\Contracts\VipWares::class)->typeOptions($kinds);
        foreach ($kinds as $kind) {
            $d = \Modules\Vip\Support\Privileges\PrivilegeKinds::get($kind) ?? [];
            $options[$kind] ??= \Modules\Vip\Support\Privileges\PrivilegeKinds::nameOf((int) $kind);
        }

        return $options;
    }

}
