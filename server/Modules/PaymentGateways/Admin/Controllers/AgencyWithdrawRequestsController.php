<?php

namespace Modules\PaymentGateways\Admin\Controllers;

use App\Admin\Controllers\MainController;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Modules\PaymentGateways\Admin\Actions\AgencyRequestDecision;
use Modules\PaymentGateways\Admin\Actions\ApproveAgencyWithdrawAction;
use Modules\PaymentGateways\Admin\Actions\RejectAgencyWithdrawAction;
use Modules\PaymentGateways\Entities\AgencyWithdrawRequest;

/**
 * The charging agencies' withdraw requests: the coins held, the amount to pay out and where, and the two buttons. Index only (no create / edit / delete route exists);
 * a request is settled once, by AgencyWithdrawService, and the held coins leave the agency in the same transaction as the approval.
 */
class AgencyWithdrawRequestsController extends MainController
{
    use AgencyRequestDecision;

    /** the permission of this screen, declared in slots.panel_permissions (the same key as the approve action) */
    private const GATE = 'payment_gateways.agency-withdraw-approve';

    public $permission_name = 'agency-withdraw-requests';

    public function title()
    {
        return __('paymentgateways::admin.agency_requests.withdraw_title');
    }

    public function index(Content $content)
    {
        Permission::check(self::GATE);
        if (! self::mayDecide(Admin::user(), self::GATE)) {
            Permission::error();
        }

        return $content->title($this->title())->body($this->grid());
    }

    protected function grid()
    {
        $grid = new Grid(new AgencyWithdrawRequest);
        $grid->model()->orderByDesc('id');

        $grid->column('id', 'ID');
        $grid->column('agency_id', __('paymentgateways::admin.agency_requests.agency'))->display(fn ($id) => (string) \Illuminate\Support\Facades\DB::table('agencies')->where('id', $id)->value('name') ?: ('#' . $id));
        $grid->column('coins', __('paymentgateways::admin.agency_requests.coins'))->display(fn ($v) => number_format((float) $v));
        $grid->column('method_name', __('paymentgateways::admin.agency_requests.method'))->display(fn ($v) => e((string) $v));
        $grid->column('usd', __('paymentgateways::admin.agency_requests.price'));
        $grid->column('fee', __('paymentgateways::admin.agency_requests.fee'));
        $grid->column('net', __('paymentgateways::admin.agency_requests.net'));
        $grid->column('fields', __('paymentgateways::admin.agency_requests.fields'))->display(fn ($v) => e(collect((array) $v)->map(fn ($val, $k) => $k . ': ' . $val)->implode(' | ')));
        $grid->column('status', __('status'))->display(fn ($v) => e(__('paymentgateways::admin.agency_requests.status_' . $v)));
        $grid->column('reject_reason', __('paymentgateways::admin.agency_requests.reason'))->display(fn ($v) => e((string) $v));
        $grid->column('created_at', __('paymentgateways::admin.held_orders.date'))->display(fn ($v) => $v ? substr((string) $v, 0, 16) : '');

        $grid->disableCreateButton();
        $grid->disableBatchActions();
        $grid->disableFilter();
        $grid->disableExport();
        $grid->actions(function (Grid\Displayers\Actions $actions) {
            $actions->disableView();
            $actions->disableEdit();
            $actions->disableDelete();
            if ($this->row->status === AgencyWithdrawRequest::PENDING) {
                $actions->add(new ApproveAgencyWithdrawAction());
                $actions->add(new RejectAgencyWithdrawAction());
            }
        });

        return $grid;
    }
}
