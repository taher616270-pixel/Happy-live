<?php

namespace Modules\PaymentGateways\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\PaymentGateways\Helpers\ShippingAgencyHelper;
use Modules\PaymentGateways\Helpers\ShippingScopeHelper;
use Modules\PaymentGateways\Http\Controllers\Concerns\ToastsOnlySafeMessages;
use Modules\PaymentGateways\Services\ShippingAgencyCoinsEngine;

/**
 * A country sells coins to a charge agency: countries.coins -> agencies.coins (the chain admin -> region -> country -> charge agency
 * -> user; the position that used to stand between country and agency is gone, owner 2026-11-05).
 *
 * Served under the country portal (/country) because the seller is a country account, but the handler and its money engine live in
 * the feature that owns the agency end. The seller is always Auth::id(); the request only names the agency and the amount. Scope is
 * fail-closed: a country sells only to a verified charge agency of its own country.
 */
class CountrySellsToAgencyController extends Controller
{
    use ToastsOnlySafeMessages;

    public function sell(Request $request)
    {
        try {
            $data = $request->validate([
                'amount'        => 'required|integer|min:1',
                'target_id'     => 'required|integer',
                'operation_key' => 'required|string|max:64',
            ]);

            // the sale button of the country wallet page is drawn for this capability (the same one that charges an agency in the panel):
            // the route holds the same gate, a hidden button is not one
            $actor = Auth::user();
            if (! $actor || ! ($actor->can('add-switch-coin-recharge') || $actor->can('*'))) {
                throw new \RuntimeException(__('you dont have permission'));
            }

            $seller = AdminUser::ofType('country')->findOrFail(Auth::id());

            // the wallet freeze is checked inside the sale transaction, under lock (ShippingAgencyCoinsEngine)
            if ($seller->earnings_transfer_enabled == 1) {
                throw new \RuntimeException(__('paymentgateways::api_responses.freeze_transfer_charger'));
            }

            $agency = ShippingScopeHelper::sellableAgency($seller, $data['target_id']);
            if (!$agency) {
                throw new \RuntimeException(__('This agency not found'));
            }
            if ($agency->is_frozen == 1) {
                throw new \RuntimeException(__('it_agency_freez_charge'));
            }

            $applied = app(ShippingAgencyCoinsEngine::class)->sellToAgency(
                $seller,
                $agency,
                (int) $data['amount'],
                $data['operation_key']
            );

            admin_toastr($applied ? __('Charged successfully') : __('Already processed'), 'success');

            return back();
        } catch (\Throwable $e) {
            admin_toastr($this->safeToastMessage($e), 'error');

            return back();
        }
    }
}
