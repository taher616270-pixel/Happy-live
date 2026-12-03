<?php

namespace Modules\PaymentGateways\Admin\Controllers;

use App\Admin\Controllers\MainController;

use Modules\Wallet\Admin\Concerns\ChargeReportTrait;
use App\Models\User;

/**
 * Charges made to one USER (/admin/user-charges-report/{id}). The page itself is the shared
 * ChargeReportTrait; this class states what is the user's own.
 */
class UserChargeReportController extends MainController
{
    use ChargeReportTrait;

    public $permission_name = 'charger-reports';

    /** the user's report is the one charge report that offers its export (wallet 4df8afa683); the country and region reports share the page and refuse it */
    protected function chargeReportAllowsExport(): bool
    {
        return true;
    }

    protected function chargeReportBoxTitle(): ?string
    {
        return __('user');
    }

    protected function chargeReportScope($model): void
    {
        $model
            ->where('user_id', '=', $this->chargeReportId())->where('user_type', 'user')
            ->orderByDesc('created_at')->with(['sender', 'receiver', 'reason']);
    }

    protected function chargeReportReason($charge)
    {
        return $charge->reason->first();
    }

    /** the `reason` relation is loaded with the page above: nothing more to read */
    protected function chargeReportPrefetchReasons($charges): void
    {
    }

    protected function chargeReportHeader(): string
    {
        // a deleted user's report is a real one (the scope reads trashed rows too); only a user that never existed is a 404
        $user = User::withTrashed()->findOrFail($this->chargeReportId());
        return view('payment_gateways::report.usersCharge', compact('user'))->render();
    }
}
