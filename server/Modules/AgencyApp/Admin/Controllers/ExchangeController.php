<?php

namespace Modules\AgencyApp\Admin\Controllers;

use App\Admin\Controllers\MainController;

use Encore\Admin\Auth\Permission;
use Modules\AgencyApp\Entities\Exchange;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Show;
use Encore\Admin\Layout\Content;

class ExchangeController extends MainController
{

    public function store()
    {
        Permission::check('create-' . $this->permission_name);

        return parent::store();
    }
    /**
     * Title for current resource.
     *
     * @var string
     */


    public $permission_name = 'exchange';
    public function index(Content $content)
    {
        return parent::index($content
            ->title(trans('Exchanges'))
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
        return parent::show($id, $content
            ->title(trans('Exchanges'))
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
            ->title(trans('Exchanges'))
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
            ->title(trans('Exchanges'))
            ->body($this->form()));
    }


    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {
        $grid = new Grid(new Exchange());

        $grid->column('id', __('ID'))->sortable();
        $grid->column('diamonds', __('diamonds'))->display(function ($usd) {

            $image = asset('images/diamond.jpg'); // تأكد من أن الصورة موجودة

            return "<div style='display: flex; align-items: center; gap: 5px;'>
                        <span>{$usd}</span>
                        <img src='{$image}' alt='USD' width='20' height='20'>
                    </div>";
        });
        $grid->column('value', __('value'))->display(function ($value) {
            // the coin picture the admin set (the wallet's): no wallet, no picture
            $image = \App\Support\FeatureCalls::call('wallet.coin_image_url', null);
            $img = $image ? "<img src='" . e($image) . "' alt='USD' width='20' height='20'>" : '';
            return "<div style='display: flex; align-items: center; '>

                        <span>{$value}</span>
                          {$img}
                    </div>";
        });

        $grid->column('type', __('type'));
        $this->extendGrid($grid);
        $grid->disableExport();

        return $grid;
    }

    /**
     * Make a show builder.
     *
     * @param mixed   $id
     * @return Show
     */
    protected function detail($id)
    {
        $show = new Show(Exchange::findOrFail($id));

        //        $show->field('id', __('ID'));
        //        $show->field('created_at', __('Created at'));
        //        $show->field('updated_at', __('Updated at'));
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
        $form = new Form(new Exchange());
        $this->disableFormTools($form);

        $form->display('id', __('ID'));
        // voice-room/meow-live-backend#394: exchanges.value went DOUBLE -> BIGINT
        // (stage 12). Without ->rules('integer') an admin typing 1.75 was
        // silently stored as 2 - the column's own type now does the rounding
        // instead of refusing the input. diamonds is the same risk (always an
        // integral diamond count) even though it was never DOUBLE itself.
        $form->number('diamonds', __('diamonds'))->rules('required|integer|min:0');
        $form->number('value', __('value'))->rules('required|integer|min:0');
        $form->select('type', __('type'))->options([0 => __('coin')])->default(0)->rules('required|in:0');

        return $form;
    }
}
