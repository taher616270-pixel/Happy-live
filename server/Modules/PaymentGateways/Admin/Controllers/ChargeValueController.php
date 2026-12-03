<?php

namespace Modules\PaymentGateways\Admin\Controllers;

use App\Admin\Controllers\MainController;

use Modules\PaymentGateways\Entities\ChargeValue;
use App\Http\Controllers\Controller;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Controllers\HasResourceActions;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Encore\Admin\Show;

class ChargeValueController extends MainController
{

    public function store()
    {
        Permission::check('create-' . $this->permission_name);

        return parent::store();
    }

    use HasResourceActions;
    public function title()
    {
        return __('Charge values');
    }

    public $permission_name = 'charge';
    public $hiddenColumns = [

    ];

    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {
        $grid = new Grid(new ChargeValue);

        $grid->id('ID');
        $grid->column('usd',__ ('usd'));
        $grid->column('value',__ ('value'));
        $grid->column('type',__ ('type'))->using (
            [
                0=>__('coin'),
                1=>__('silver coin')
            ]
        );
        $grid->column('usd_img',__ ('usd image'))->image ('',30);
        $grid->column('type_img',__ ('type image'))->image ('',30);
        $this->extendGrid ($grid);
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
        $show = new Show(ChargeValue::findOrFail($id));

        $this->extendShow ($show);
        return $show;
    }

    /**
     * Make a form builder.
     *
     * @return Form
     */
    protected function form()
    {
        $form = new Form(new ChargeValue);

        $form->display('ID');
        $form->decimal('usd', __('usd'));
        $form->number('value', __('value'))->rules('required|integer|min:0');
        $form->select('type', __('type'))->options(
            fn ($value) => (int) $value === 1 ? [0 => __('coin'), 1 => __('silver coin')] : [0 => __('coin')]
        )->default(0)->rules('in:0,1');
        $form->saving(function (Form $form) {
            $kept = $form->model()->exists && (int) $form->model()->type === 1;
            if ((int) $form->type === 1 && ! $kept) {
                return back()->withInput()->withErrors(['type' => __('The silver coin is no longer sold')]);
            }
        });
        $form->image('usd_img', 'usd_img');
        $form->image('type_img', 'type_img');

        return $form;
    }
}
