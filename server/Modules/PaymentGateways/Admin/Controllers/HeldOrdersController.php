<?php

namespace Modules\PaymentGateways\Admin\Controllers;

use App\Admin\Controllers\MainController;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Modules\PaymentGateways\Admin\Actions\DeliverHeldOrderAction;
use Modules\PaymentGateways\Services\HeldOrderDelivery;
use Modules\Wallet\Entities\CoinLog;

/**
 * The orders that were paid but kept pending because their coins would have passed the largest balance (pending_reason = balance_ceiling).
 * Index only (no create / edit / delete route exists); the one button delivers the order through the gateway's own idempotent path.
 */
class HeldOrdersController extends MainController
{
    public $permission_name = 'held-orders';

    public function title()
    {
        return __('paymentgateways::admin.held_orders.title');
    }

    public function index(Content $content)
    {
        Permission::check('payment_gateways.deliver-held-orders');
        if (! DeliverHeldOrderAction::mayDeliver(Admin::user())) {
            Permission::error();
        }

        return $content->title($this->title())->body($this->grid());
    }

    protected function grid()
    {
        $grid = new Grid(new CoinLog);
        $grid->model()->where('status', 0)->whereIn('pending_reason', HeldOrderDelivery::REASONS)->with('user:id,uid')->orderByDesc('id');

        $grid->column('id', 'ID');
        $grid->column('uid', __('paymentgateways::admin.held_orders.user'))->display(fn () => $this->user_type === \App\Models\User::class ? $this->user?->uid : __('paymentgateways::admin.held_orders.agency') . ' #' . $this->user_id);
        $grid->column('pending_reason', __('paymentgateways::admin.held_orders.reason'))->display(fn ($v) => __('paymentgateways::admin.held_orders.reason_' . $v));
        $grid->column('method', __('paymentgateways::admin.held_orders.method'));
        $grid->column('obtained_coins', __('paymentgateways::admin.held_orders.coins'))->display(fn ($v) => number_format((float) $v));
        $grid->column('paid_usd', __('paymentgateways::admin.held_orders.paid'));
        $grid->column('trx', __('paymentgateways::admin.held_orders.reference'));
        $grid->column('created_at', __('paymentgateways::admin.held_orders.date'))->display(fn ($v) => $v ? substr((string) $v, 0, 16) : '');

        $grid->disableCreateButton();
        $grid->disableBatchActions();
        $grid->disableFilter();
        $grid->disableExport();
        $grid->actions(function (Grid\Displayers\Actions $actions) {
            $actions->disableView();
            $actions->disableEdit();
            $actions->disableDelete();
            $actions->add(new DeliverHeldOrderAction());
        });

        return $grid;
    }
}
