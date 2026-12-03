<?php

namespace Modules\Mall\Admin\Controllers;

use Encore\Admin\Auth\Permission;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use App\Helpers\Common;
use Illuminate\Support\Str;
use Encore\Admin\Layout\Content;
use Encore\Admin\Widgets\Box;
use App\Admin\Controllers\MainController;
use App\Admin\Support\MediaTypeForm;
use Encore\Admin\Controllers\HasResourceActions;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Row;

class DedicateWareController extends MainController
{

    public function store()
    {
        Permission::check('create-' . $this->permission_name);

        return parent::store();
    }
    use HasResourceActions;
    public $permission_name = 'gift-from-the-store';

    public function index(Content $content)
    {
        session(['last_ware_type' => request()->get('type', 1)]);
        return parent::index($content
            ->title(trans('Gift from the store'))
            ->row(function (Row $row) {
                $row->column(12, $this->tabsComponent());
            })
            ->row(function (Row $row) {
                $row->column(12, $this->grid());
            }));
    }
    /**
     * The kinds this screen names: the ones the dedicate form offers plus the kinds an installed add-on offers, never the whole enum
     * (its other cases are the kinds of features that are not installed: badge, kick and ban protection, anonymous entry...).
     *
     * @return array<int,string>
     */
    public static function typeNames(): array
    {
        return \Modules\Mall\Services\StoreTypes::options(array_values(array_unique([
            ...array_keys(\Modules\Mall\Support\WareTypes::DEDICATE),
            ...\Modules\Mall\Services\StoreTypes::offeredTypes(),
        ])));
    }

    private function tabsComponent()
    {
        $content = new Row();

        // Define your type mapping
        $typeMap = \Modules\Mall\Support\WareTypes::SELECTED_USED;

        $types =  collect($typeMap);
        $currentType = request()->get('type', $types->keys()->first());

        $box = new Box(content: view('mall::ware_tables', [
            'types' => $types,
            'currentType' => $currentType
        ]));

        $content->column(12, $box);

        return $content;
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
        return parent::show($id, $content
            ->title(trans('wares'))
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
        return parent::edit($id, $content
            ->title(trans('wares'))
            ->body($this->form()->edit($id)));
    }

    public function create(Content $content)
    {
        return parent::create($content
            ->title(trans('wares'))
            ->body($this->form()));
    }
    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {
        $type = request()->get('type', 4);

        $grid = new Grid(app(\Modules\Mall\Contracts\WareCatalog::class)->model());
        $grid->model()->orderByDesc('created_at');

        $grid->model()->where('type',  $type)->whereIn('get_type', [4,6]);
        if (\Modules\Mall\Services\StoreKindHooks::get($type, 'ownDedicateScreen') === true) {
            $grid->model()->whereRaw('1 = 0');
        }

        $grid->id('ID');
        $grid->column('name', __('name'));
        if (\Modules\Mall\Support\StorePayment::open()) {
            $grid->column('price', __('price'))->currency();
        }
        $grid->column('show_img', __('show_img'))->display(function ($path) {
            /** @var Ware $this */
            $defaultImage = asset("images/ware-image.jpg");
            $url = getImagePath($path) ?? $defaultImage;
            if (!isImageExists($url)) {
                $url = $defaultImage;
            }
            return \App\Admin\Support\GridImage::product($url, $this->id);
        });
        $grid->column('img2', __('show_img'))->display(function ($path) {
            /** @var Ware $this */
            $defaultImage = asset("images/ware-image.jpg");
            $url = getImagePath($path) ?? $defaultImage;
            if (!isImageExists($url)) {
                $url = $defaultImage;
            }
            return \App\Admin\Support\GridImage::product($url, $this->id);
        });

        $grid->column('type', __('type'))->select(self::typeNames());
        if (Admin::user()->can('gift-switch-' . $this->permission_name) || Admin::user()->can('*')) {
            $grid->column('return', __('dedicate'))->display(function () {

                return (new \Modules\Mall\Admin\Actions\WareDedicateAction($this->id))->render();
            });
        }

        $grid->disableExport();
        $grid->disableActions();
        $grid->actions(function ($actions) {
            $actions->disableDelete();
            $actions->disableEdit();
            $actions->disableView();
            // $actions->add(new DedicateAction());
        });
        $grid->disableCreateButton();
        $grid->disableRowSelector();

        return $grid;
    }

    /**
     * Make a form builder.
     *
     * @return Form
     */
    protected function form()
    {
        $form = new Form(app(\Modules\Mall\Contracts\WareCatalog::class)->model());

        $form->display('ID');
        $form->select('get_type', trans('Base type'))->options(
            [
                1 => trans('vip level automatic acquisition'),
                //               2=>trans ('activity'),
                //               3=>trans ('treasure box'),
                4 => __('purchase'),
                //    6=>trans ('limited time purchase'),
                //               7=>trans ('treasure box point exchange'),
                //               8=>trans ('cp level unlock'),
            ]
        )->default(4);
        $form->select('type', trans('type'))->options(
            translate(\Modules\Mall\Support\WareTypes::DEDICATE)
        )->rules('required');
        $form->text('name', trans('name'));
        $form->text('title', trans('title'));
        if (!$form->isEditing()) {
            if (Admin::user()->can('add_ware_price') || Admin::user()->can('*')) {
                $form->currency('price', __('price'))->symbol('🪙')->digits(0);
                $form->switch('enable', trans('enable'))->states(Common::getSwitchStates());
            }
        }
        if ($form->isEditing()) {
            if (Admin::user()->can('edit_ware_price') || Admin::user()->can('*')) {
                $form->currency('price', __('price'))->symbol('🪙')->digits(0);
                $form->switch('enable', trans('enable'))->states(Common::getSwitchStates());
            }
        }
        //        $form->number('score', trans('score'));
        $form->number('level', trans('level'));
        $form->text('key', trans('key'));
        $form->image('show_img', trans('img'))->default('1.png')->rules('required');

        //        $form->image('img1', trans('img'));
        $form->file('img2', trans('svg'));
        $form->select('image_type', __('image_type'))->options(\Modules\AnimatedMedia\Support\AnimatedMedia::formOptions(['svga', 'alpha', 'mp4', 'vap', 'image']))->required();
        MediaTypeForm::autoDetect(['img2' => 'image_type']);
        $form->saving(function (Form $form) {
            MediaTypeForm::resolveOnSaving($form, 'img2', 'image_type');
        });
        //        $form->file('img3', trans('video'));
        $form->color('color', trans('color'));
        // #420: a product always has a duration (1-255 days); 0 / blank used to mean permanent.
        $form->duration('expire', trans('expire'));

        //        $form->number('sort', 'sort');
        $form->number('num', __('num'));

        return $form;
    }
}
