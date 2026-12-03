<?php

namespace Modules\PaymentGateways\Admin\Actions;

use Encore\Admin\Actions\RowAction;
use Encore\Admin\Facades\Admin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Modules\PaymentGateways\Entities\AgencyWithdrawRequest;
use Modules\PaymentGateways\Services\AgencyWithdrawService;

/**
 * Approve a charging agency withdraw request (owner 2026-11-18). The press carries nothing: the request has its own figures, and the
 * service settles it once under the lock of the request row.
 */
class ApproveAgencyWithdrawAction extends RowAction
{
    use AgencyRequestDecision;

    public const PERMISSION = 'payment_gateways.agency-withdraw-approve';

    public $name;

    public function __construct()
    {
        parent::__construct();
        $this->name = __('paymentgateways::admin.agency_requests.approve');
    }

    public function authorize($user, $model = null): bool
    {
        return self::mayDecide($user, self::PERMISSION) && ($model === null || $model instanceof AgencyWithdrawRequest);
    }

    public function handle(Model $model, Request $request)
    {
        return $this->verdict(self::PERMISSION, fn () => app(AgencyWithdrawService::class)->decide((int) $model->getKey(), true, (int) Admin::user()->id), 'paymentgateways::admin.agency_requests.approved');
    }

    public function dialog()
    {
        $this->confirm(__('paymentgateways::admin.agency_requests.confirm_withdraw'), '', []);
    }
}
