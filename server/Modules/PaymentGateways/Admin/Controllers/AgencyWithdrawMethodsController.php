<?php

namespace Modules\PaymentGateways\Admin\Controllers;

use App\Admin\Controllers\MainController;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Controllers\HasResourceActions;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Show;
use Modules\PaymentGateways\Entities\AgencyWithdrawMethod;

/**
 * The ways a charging agency takes its balance out (owner 2026-11-18): a name, a picture, the commission and the minimum / maximum in dollars, the fields the
 * agent fills, and the text he reads. They are the agency settings' own, not the withdrawal add-on's. The screen is the charge system's (permission_name charge).
 */
class AgencyWithdrawMethodsController extends MainController
{
    use HasResourceActions;

    public $permission_name = 'charge';
    public $hiddenColumns = [];

    public function title()
    {
        return __('paymentgateways::admin.agency_requests.methods_title');
    }

    public function store()
    {
        Permission::check('create-' . $this->permission_name);

        return parent::store();
    }

    protected function grid()
    {
        $grid = new Grid(new AgencyWithdrawMethod);

        $grid->id('ID');
        $grid->column('name', __('paymentgateways::admin.agency_requests.method'))->display(fn ($v) => e((string) $v));
        $grid->column('image', __('Photo'))->image('', 30);
        $grid->column('fee_percent', __('paymentgateways::admin.agency_requests.fee_percent'));
        $grid->column('min_amount', __('paymentgateways::admin.agency_requests.min_amount'));
        $grid->column('max_amount', __('paymentgateways::admin.agency_requests.max_amount'));
        $grid->column('status', __('status'))->display(fn ($v) => $v ? __('paymentgateways::admin.state_open') : __('paymentgateways::admin.state_closed'));
        $this->extendGrid($grid);

        return $grid;
    }

    protected function detail($id)
    {
        $show = new Show(AgencyWithdrawMethod::findOrFail($id));
        $this->extendShow($show);

        return $show;
    }

    protected function form()
    {
        $form = new Form(new AgencyWithdrawMethod);

        $form->display('ID');
        $form->text('name', __('paymentgateways::admin.agency_requests.method'))->rules('required|string|max:80');
        $form->image('image', __('Photo'));
        $form->decimal('fee_percent', __('paymentgateways::admin.agency_requests.fee_percent'))->rules('required|numeric|between:0,100')->default(0);
        $form->decimal('min_amount', __('paymentgateways::admin.agency_requests.min_amount'))->rules('required|numeric|min:0')->default(0);
        $form->decimal('max_amount', __('paymentgateways::admin.agency_requests.max_amount'))->rules('nullable|numeric|min:0');
        $form->textarea('instructions', __('paymentgateways::admin.agency_requests.instructions'))->rules('nullable|string|max:2000');
        $form->number('sort', __('paymentgateways::admin.agency_requests.sort'))->default(0)->rules('integer|min:0');
        $form->switch('status', __('status'))->states([
            'on' => ['value' => 1, 'text' => __('paymentgateways::admin.state_open'), 'color' => 'primary'],
            'off' => ['value' => 0, 'text' => __('paymentgateways::admin.state_closed'), 'color' => 'default'],
        ])->default(1);
        $form->hasMany('fields', __('paymentgateways::admin.agency_requests.fields'), function (Form\NestedForm $nested) {
            $nested->text('name', __('paymentgateways::admin.agency_requests.field_name'))->rules('required|string|max:80');
            $nested->select('type', __('paymentgateways::admin.agency_requests.field_type'))->options(['text' => 'text', 'number' => 'number'])->default('text')->rules('in:text,number');
            $nested->switch('required', __('paymentgateways::admin.agency_requests.field_required'))->default(1);
            $nested->number('sort', __('paymentgateways::admin.agency_requests.sort'))->default(0);
        });
        $form->saving(function (Form $form) {
            // a method asks for dollars between a minimum and a maximum, never a maximum under its minimum
            $min = (string) ($form->min_amount ?? '0');
            $max = $form->max_amount;
            if ($max !== null && $max !== '' && is_numeric($max) && is_numeric($min) && bccomp((string) $max, $min, 4) < 0) {
                return back()->withInput()->withErrors(['max_amount' => __('paymentgateways::admin.agency_requests.max_below_min')]);
            }
            if ($max === '') {
                $form->max_amount = null;
            }
        });

        return $form;
    }
}
