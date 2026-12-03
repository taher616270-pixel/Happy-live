<?php

namespace Modules\PaymentGateways\Admin\Controllers;

use App\Admin\Controllers\MainController;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Modules\PaymentGateways\Admin\Actions\AgencyRequestDecision;
use Modules\PaymentGateways\Admin\Actions\ApproveAgencyTopupAction;
use Modules\PaymentGateways\Admin\Actions\RejectAgencyTopupAction;
use Modules\PaymentGateways\Entities\AgencyTopupRequest;

/**
 * The charging agencies' top-up requests: the transfer the agent made, the receipt, and the two buttons. Index only (no create / edit / delete route exists);
 * a request is settled once, by AgencyTopupService, and the coins are added to the agency in the same transaction as the approval.
 */
class AgencyTopupRequestsController extends MainController
{
    use AgencyRequestDecision;

    /** the permission of this screen, declared in slots.panel_permissions (the same key as the approve action) */
    private const GATE = 'payment_gateways.agency-topup-approve';

    public $permission_name = 'agency-topup-requests';

    public function title()
    {
        return __('paymentgateways::admin.agency_requests.topup_title');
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
        $grid = new Grid(new AgencyTopupRequest);
        $grid->model()->orderByDesc('id');

        $grid->column('id', 'ID');
        $grid->column('agency_id', __('paymentgateways::admin.agency_requests.agency'))->display(fn ($id) => (string) \Illuminate\Support\Facades\DB::table('agencies')->where('id', $id)->value('name') ?: ('#' . $id));
        $grid->column('coins', __('paymentgateways::admin.agency_requests.coins'))->display(fn ($v) => number_format((float) $v));
        $grid->column('usd', __('paymentgateways::admin.agency_requests.price'));
        $grid->column('discount_percent', __('paymentgateways::admin.agency_requests.discount'))->display(fn ($v) => $v === null ? '' : rtrim(rtrim((string) $v, '0'), '.') . '%');
        $grid->column('usd_due', __('paymentgateways::admin.agency_requests.due'));
        $grid->column('receipt_path', __('paymentgateways::admin.agency_requests.receipt'))->display(fn ($v) => '<a href="' . e(\Modules\PaymentGateways\Services\AgencyTopupService::receiptUrl($v)) . '" target="_blank" rel="noopener noreferrer">' . e(__('paymentgateways::admin.agency_requests.open_receipt')) . '</a>');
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
            if ($this->row->status === AgencyTopupRequest::PENDING) {
                $actions->add(new ApproveAgencyTopupAction());
                $actions->add(new RejectAgencyTopupAction());
            }
        });

        return $grid;
    }
}
