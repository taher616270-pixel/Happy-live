<?php

namespace Modules\Vip\Admin\Controllers;

use App\Admin\Controllers\MainController;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Show;
use App\Helpers\Common;
use Modules\Vip\Entities\VipPrivilege;
use App\Admin\Support\MediaTypeForm;
use Encore\Admin\Controllers\HasResourceActions;
use Encore\Admin\Layout\Content;
use Encore\Admin\Facades\Admin;

class WareVipController extends MainController
{

    public function store()
    {
        Permission::check('create-' . $this->permission_name);

        return parent::store();
    }
    public function update($id)
    {
        $request = request();
        \Modules\Vip\Admin\Support\VipWareFormFields::scrub($request, $request->input('type', app(\Modules\Vip\Contracts\VipWares::class)->valueOf($id, 'type')));

        return parent::update($id);
    }

    /**
     * Title for current resource.
     *
     * @var string
     */
    use HasResourceActions;
    public $permission_name = 'wares-vips';
    public function index(Content $content)
    {
        return parent::index($content
            ->title(trans('wares-vips'))
            ->body($this->grid()));
    }

    /**
     * Show interface.
     *
     * @param mixed $id
     * @param Content $content
     * @return Content
     */
    public function show($id, Content $content)
    {
        return parent::show($id,$content
            ->title(trans('wares-vips'))
            ->body($this->detail($id)));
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
        return parent::edit($id,$content
            ->title(trans('wares-vips'))
            ->body($this->form()->edit($id)));
    }

    public function create(Content $content)
    {
        return parent::create($content
            ->title(trans('wares-vips'))
            ->body($this->form()));
    }

    /** @return array<int,string> type => label, of the kinds an installed feature registered (VIP's own icon included) */
    private static function typeOptions(): array
    {
        return \Modules\Vip\Support\Privileges\PrivilegeKinds::query()->pluck('name', 'type')
            ->map(fn ($name, $type) => app(\Modules\Vip\Contracts\VipWares::class)->typeLabel($type, $name))->toArray();
    }

    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {
        $grid = new Grid(new (app(\Modules\Vip\Contracts\VipWares::class)->modelClass()));

        $grid->model()->where('get_type', 1)->orderByDesc('is_active_for_vip');
        $grid->filter(function (Grid\Filter $filter) {
            $filter->expand();
            $filter->column(1 / 2, function ($filter) {
                $filter->equal('level', __('level'));
            });

            $filter->column(1 / 2, function ($filter) {

                $filter->equal('type', __('type'))->select(self::typeOptions());
            });
        });

        $grid->id(__('ID'));
        $grid->column('get_type', __('how_to_get_it'))->select(
            [
                1 => trans('vip level automatic acquisition'),
                //               2=>trans ('activity'),
                //               3=>trans ('treasure box'),
                4 => trans('purchase'),
                //               5=>trans ('background modification'),
                6 => trans('limited time purchase'),
                //               7=>trans ('treasure box point exchange'),
                //               8=>trans ('cp level unlock'),
            ]
        );
        // the kinds the installed features registered (and the icon): an old row of a kind nobody registers shows its raw value, not a name
        $grid->column('type', __('type'))->select(self::typeOptions());
        $grid->column('name', __('name'))->editable();
        $grid->title(__('title'));
        $grid->column('price', __('price'))->currency();
        //        $grid->score('score');
        $grid->level(__('level'));
        $grid->column('show_img', __('show_img'))->display(function ($path) {
            return \App\Admin\Support\GridImage::productPath($path, $this->id);
        });
        $grid->column('color', __('vip product color'));
        $grid->expire(__('expire'));
        if (Admin::user()->can('edit_ware_price') || Admin::user()->can('*')) {
        $grid->column('enable', __('vip product status'))->switch(Common::getSwitchStates());
        }
        $grid->column('is_active_for_vip', __('vip product active for vip'))->switch(Common::getSwitchStates());
        $grid->sort(__('sort'), __('sort'));
        $this->extendGrid($grid);
        $grid->disableExport();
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
        $show = new Show(app(\Modules\Vip\Contracts\VipWares::class)->findOrFail($id));

        $show->field('id', __('Id'));
        $show->field('get_type', __('Get type'));
        $show->field('type', __('Type'));
        $show->field('name', __('Name'));
        $show->field('title', __('Title'));
        $show->field('price', __('Price'));
        $show->field('score', __('Score'));
        $show->field('level', __('Level'));
        $show->field('show_img', __('Show img'));
        $show->field('img1', __('Img1'));
        $show->field('img2', __('Img2'));
        $show->field('img3', __('Img3'));
        $show->field('color', __('Color'));
        $show->field('expire', __('Expire'));
        $show->field('enable', __('Enable'));
        $show->field('sort', __('Sort'));
        $show->field('created_at', __('Created at'));
        $show->field('updated_at', __('Updated at'));
        $show->field('num', __('Num'));
        $show->field('is_active_for_vip', __('Is active for vip'));

        return $show;
    }

    /**
     * Make a form builder.
     *
     * @return Form
     */
    protected function form()
    {
        $form = new Form(new (app(\Modules\Vip\Contracts\VipWares::class)->modelClass()));

        if ($form->isEditing()) {
            $form->display('ID');
        }
        // #737: the one way to get a VIP product is the level, so there is nothing to pick: a new product takes it
        if (! $form->isEditing()) {
            $form->hidden('get_type')->default(1);
        }
        $privilegeTypes = function () {
            $privileges = [];
            foreach (\Modules\Vip\Support\Privileges\PrivilegeKinds::query()->get() as $pri) {
                $privileges[$pri->type] = app(\Modules\Vip\Contracts\VipWares::class)->typeLabel($pri->type, $pri->name);
            }
            return $privileges;
        };
        $stored = $form->isEditing() ? app(\Modules\Vip\Contracts\VipWares::class)->find(request()->route('wares_vip') ?? collect(request()->route()->parameters())->first()) : null;
        // a delete builds this form only to reach Form::destroy, which wipes the files of the form's own file fields ahead of the row, and the kind
        // the request names (the address or the body of a delete may carry a type) would give it those fields: the form of a delete has no file
        // field, and the pictures of a deleted product go with the store's own delete of the row, once it has committed
        $kind = $this->isDeleting() ? null : \Modules\Vip\Admin\Support\VipWareFormFields::formType(request(), $stored?->type, $privilegeTypes());
        $form->select('type', trans('type'))->options($privilegeTypes)->attribute(['id' => 'type', 'data-navigate-param' => 'type'])->default(request('type'))->rules('required');
        // ONE name and ONE title, typed in the panel's default language; the other languages come from the translation page
        $form->text('name', trans('name'));
        $form->text('title', trans('title'));
        if (!$form->isEditing()) {
            if (Admin::user()->can('add_ware_price') || Admin::user()->can('*')) {
                $form->currency('price', __('price'))->symbol('🪙')->digits(0);
                $form->switch('enable', __('vip product status'))->states(Common::getSwitchStates());
            }
        }
        if ($form->isEditing()) {
            if (Admin::user()->can('edit_ware_price') || Admin::user()->can('*')) {
                $form->currency('price', __('price'))->symbol('🪙')->digits(0);
                $form->switch('enable', __('vip product status'))->states(Common::getSwitchStates());
            }
        }
        //        $form->number('score', trans('score'));
        $form->number('level', trans('level'))->default(request('level'))->rules(
            'required|numeric|min:1',
            [
                'min'   => 'levels can not be 0',
            ]
        );
        if (\Modules\Vip\Admin\Support\VipWareFormFields::has($kind, \Modules\Vip\Admin\Support\VipWareFormFields::KEY)) {
            $form->text('key', trans('key'));
        }
        if (\Modules\Vip\Admin\Support\VipWareFormFields::has($kind, \Modules\Vip\Admin\Support\VipWareFormFields::PICTURE)) {
            $form->image('show_img', trans('img'))->default('1.png');
        }
        if (\Modules\Vip\Admin\Support\VipWareFormFields::has($kind, \Modules\Vip\Admin\Support\VipWareFormFields::HALF)) {
            $form->switch('half_image_profile', trans('half image'))->states(Common::getSwitchStates());
        }
        if (\Modules\Vip\Admin\Support\VipWareFormFields::has($kind, \Modules\Vip\Admin\Support\VipWareFormFields::ANIMATION)) {
            $form->file('img2', __('vip product svg'));
            $form->select('image_type', __('image_type'))->options(
                [
                    'svga' => __('svga'),
                    'vap' => __('vap'),
                    'pag' => __('pag'),
                    'alpha' => __('alpha'),
                    'mp4' => __('mp4'),
                    'image' => __('image'),
                ]
            )->rules(function ($form) {
                // Add a conditional validation rule for 'image_type'
                if ($form->model()->img2) {  // Check if img2 is uploaded
                    return 'required';
                }
                return 'nullable';  // If no image uploaded, 'image_type' is not required
            });
            MediaTypeForm::autoDetect(['img2' => 'image_type']);
        }
        $form->saved(function (Form $form) {
            self::levelCarriesItsKind($form->model());
        });
        $form->saving(function (Form $form) {
            if (\Modules\Vip\Admin\Support\VipWareFormFields::has($form->input('type') ?? $form->model()->type, \Modules\Vip\Admin\Support\VipWareFormFields::ANIMATION)) {
                MediaTypeForm::resolveOnSaving($form, 'img2', 'image_type');
            }
        });
        //        $form->file('img3', trans('video'));
        $form->color('color', __('vip product color'));
        // a VIP product lasts as long as the VIP does: 0 is its normal value (the level form creates its products with expire 0), so this is a
        // plain number of days, not the duration field that refuses 0; a refusal is shown by the field as any other
        $form->number('expire', trans('expire'))
            ->rules(['required', 'integer', 'min:0', 'max:' . \App\Support\DayCount::maxDays()])
            ->default(0)
            ->help(__('vip::feature.product_expire_help'));

        $form->switch('is_active_for_vip', __('vip product active for vip'))->states(Common::getSwitchStates());
        //        $form->number('sort', 'sort');
        $form->number('num', __('vip product quantity'));

        return $form;
    }

    /**
     * A product saved active for a level makes that level carry its kind. What a holder is given is the active products of the kinds the level
     * carries (vip_prev): a product on its own gave nothing, and the next save of the level form, which switches off every product of a kind it
     * does not carry, took the frame, the entrance and the bubble off again (only the icon, which every level has, stayed on).
     */
    private static function levelCarriesItsKind($ware): void
    {
        if ((int) $ware->get_type !== 1 || ! $ware->is_active_for_vip || ! $ware->enable || ! $ware->level) {
            return;
        }
        $kind = (int) $ware->type;
        $data = \Modules\Vip\Support\Privileges\PrivilegeKinds::get($kind);
        if ($data === null || \Modules\Vip\Support\Privileges\PrivilegeKinds::isSwitch($kind) || ($data['default'] ?? false)) {
            return;
        }
        $level = \Modules\Vip\Entities\OVip::query()->where('level', $ware->level)->first();
        $privilege = \Modules\Vip\Support\Privileges\PrivilegeKinds::query()->where('type', $kind)->first();
        if ($level !== null && $privilege !== null) {
            $level->privilegs()->syncWithoutDetaching([$privilege->id]);
        }
    }

    private function isDeleting(): bool
    {
        return request()->route()?->getActionMethod() === 'destroy';
    }
}
