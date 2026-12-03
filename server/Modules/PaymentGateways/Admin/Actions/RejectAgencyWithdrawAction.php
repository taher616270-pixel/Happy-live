<?php

namespace Modules\PaymentGateways\Admin\Actions;

use Encore\Admin\Actions\RowAction;
use Encore\Admin\Facades\Admin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Modules\PaymentGateways\Entities\AgencyWithdrawRequest;
use Modules\PaymentGateways\Services\AgencyWithdrawService;

/**
 * Reject a charging agency withdraw request (owner 2026-11-18). The press carries only the reason: the request has its own figures, and the
 * service settles it once under the lock of the request row.
 */
class RejectAgencyWithdrawAction extends RowAction
{
    use AgencyRequestDecision;

    public const PERMISSION = 'payment_gateways.agency-withdraw-approve';

    public $name;

    public function __construct()
    {
        parent::__construct();
        $this->name = __('paymentgateways::admin.agency_requests.reject');
    }

    public function authorize($user, $model = null): bool
    {
        return self::mayDecide($user, self::PERMISSION) && ($model === null || $model instanceof AgencyWithdrawRequest);
    }

    public function handle(Model $model, Request $request)
    {
        return $this->verdict(self::PERMISSION, fn () => app(AgencyWithdrawService::class)->decide((int) $model->getKey(), false, (int) Admin::user()->id, (string) $request->input('reason', '')), 'paymentgateways::admin.agency_requests.rejected');
    }

    public function form()
    {
        $this->textarea('reason', __('paymentgateways::admin.agency_requests.reason'))->rules('required|string|max:255');
    }
}
