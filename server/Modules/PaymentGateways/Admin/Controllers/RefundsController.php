<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Admin\Controllers;

use App\Admin\Controllers\MainController;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Modules\PaymentGateways\Entities\PaymentRefund;
use Modules\PaymentGateways\Services\PaymentRefunds;

/**
 * The purchases a gateway or the bank took back after their coins were delivered (owner 2026-11-21 and 2026-11-25: nothing is taken back automatically; the admin
 * is told and decides). Index only: which gateway, who, what was delivered, what was paid, the buyer's balance when it was recorded, and when. Opening it clears
 * the sidebar count.
 */
final class RefundsController extends MainController
{
    public $permission_name = 'payment-refunds';

    public const PERMISSION = 'payment_gateways.browse-refunds';

    public function title()
    {
        return __('paymentgateways::admin.refunds.title');
    }

    public function index(Content $content)
    {
        Permission::check(self::PERMISSION);

        // the rows that were new are marked once this page has been drawn, so the "new" label is still on them now
        app()->terminating(fn () => PaymentRefunds::markSeen());

        return $content->title($this->title())->description(__('paymentgateways::admin.refunds.description'))->body($this->grid());
    }

    protected function grid()
    {
        $grid = new Grid(new PaymentRefund());
        $grid->model()->with('user:id,uid')->orderByDesc('id');

        $titles = app(\Modules\PaymentGateways\Support\CoinPackageCatalog::class)->titles();

        $grid->column('id', 'ID');
        $grid->column('seen_at', __('paymentgateways::admin.refunds.state'))->display(fn ($seen) => $seen === null ? e(__('paymentgateways::admin.refunds.new')) : '');
        $grid->column('gateway', __('paymentgateways::admin.refunds.gateway'))->display(fn ($v) => e((string) ($titles[$v] ?? $v)));
        $grid->column('event', __('paymentgateways::admin.refunds.event'))->display(fn ($v) => e((string) ($v ?? '-')));
        // a pushed notification is only what the push says until the gateway itself confirms it: the admin sees which is which
        $grid->column('confirmed_at', __('paymentgateways::admin.refunds.confirmation'))->display(fn ($v) => e(__($v === null ? 'paymentgateways::admin.refunds.unconfirmed' : 'paymentgateways::admin.refunds.confirmed')));
        $grid->column('uid', __('paymentgateways::admin.refunds.user'))->display(fn () => e((string) ($this->user?->uid ?? '-')));
        $grid->column('coins', __('paymentgateways::admin.refunds.coins'))->display(fn ($v) => number_format((float) $v));
        $grid->column('usd', __('paymentgateways::admin.refunds.paid'));
        $grid->column('refunded_usd', __('paymentgateways::admin.refunds.refunded'))->display(fn ($v) => $v === null ? '-' : e((string) $v));
        $grid->column('balance_at_record', __('paymentgateways::admin.refunds.balance'))->display(fn ($v) => $v === null ? '-' : number_format((float) $v));
        $grid->column('was_test', __('paymentgateways::admin.refunds.test'))->display(fn ($v) => $v ? e(__('paymentgateways::admin.refunds.yes')) : '');
        $grid->column('order_id', __('paymentgateways::admin.refunds.order'))->display(fn ($v) => e((string) ($v ?? '-')));
        $grid->column('voided_at', __('paymentgateways::admin.refunds.voided_at'))->display(fn ($v) => $v ? substr((string) $v, 0, 16) : '-');
        $grid->column('received_by', __('paymentgateways::admin.refunds.received_by'))->display(fn ($v) => e(__('paymentgateways::admin.refunds.via_' . $v)));

        $grid->disableCreateButton();
        $grid->disableBatchActions();
        $grid->disableExport();
        $grid->disableActions();
        $grid->filter(function (Grid\Filter $filter) {
            $filter->disableIdFilter();
            $filter->equal('order_id', __('paymentgateways::admin.refunds.order'));
            $filter->equal('gateway', __('paymentgateways::admin.refunds.gateway'));
        });

        return $grid;
    }
}
