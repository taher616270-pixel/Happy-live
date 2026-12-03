<?php

namespace Modules\Wallet\Http\Controllers\Api;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\Support\Renderable;
use Illuminate\Http\Request;
use Modules\Wallet\Entities\UserWithdrawal;
use Modules\Wallet\Services\WalletService;
use Illuminate\Support\Facades\Auth;

class UsersWalletController extends Controller
{

    protected WalletService $walletService;

    public function __construct(WalletService $walletService)
    {
        $this->walletService = $walletService;
    }


    /**
     * Business failures carry a message the caller is meant to read
     * ("Insufficient balance."). A database failure does not: it is logged and
     * reported generically, never with the failing SQL.
     */
    private function handleRequest(callable $callback)
    {
        try {
            return $callback();
        } catch (\Modules\Wallet\Exceptions\NotInfMoneyException $e) {
            // A client asking to move more than they have is a 422, not a server fault (it would show up as a 500 in monitoring).
            return Common::apiResponse(false, $e->getMessage(), null, 422);
        } catch (\Illuminate\Database\QueryException $e) {
            \Log::error('wallet request failed', ['error' => $e->getMessage()]);

            return Common::apiResponse(false, __('api_responses.something_went_wrong'), null, 500);
        } catch (\Exception $e) {
            return Common::apiResponse(false, $e->getMessage(), null, 500);
        }
    }


    public function transferToUser(Request $request)
    {

        if (!$request->user_id) return Common::apiResponse(false, __('this agency does not have owner'), null, 500);
        $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'amount'     => 'required|numeric|min:0.01',
        ]);

        // MEDIUM-4 fix (2026-08-31): WalletService::transfer is atomic but does
        // NOT enforce the fraud gates charge_to enforces. Mirror them here
        // (ChargeController::chargeTo + chargeToUser) before moving any money.
        if (Common::stopSwitch('stop_charge')) {
            return Common::apiResponse(false, __('wallet::api_responses.freeze_charge_settings'), null, 404);
        }
        // a transfer to a user is a charge (one of the three prices of the wallet): open on any day. The withdraw days are the withdrawal's alone (owner decision 11-13)

        $from = $request->user();
        if ($from->earnings_transfer_enabled == 1) {
            return Common::apiResponse(false, __('wallet::api_responses.freeze_transfer_charger'), null, 404);
        }

        $to = \App\Models\User::find($request->user_id);
        if (!$to) {
            return Common::apiResponse(false, __('user not found'), null, 404);
        }
        if ($to->earnings_transfer_enabled == 1) {
            return Common::apiResponse(false, __('wallet::api_responses.freeze_transfer_receiver'), null, 404);
        }

        // Fixed $1 floor for internal user transfers (owner decision
        // 2026-08-31), replacing the removed limit_daily_withdrawal gate.
        // Single source of truth shared with ChargeController: \Modules\Wallet\Support\InternalTransferFloor::MIN_USD.
        if ((float) $request->amount < \Modules\Wallet\Support\InternalTransferFloor::MIN_USD) {
            return Common::apiResponse(false, __('wallet::api_responses.min_withdrawal_amount', ['amount' => \Modules\Wallet\Support\InternalTransferFloor::MIN_USD]), null, 422);
        }

        return $this->handleRequest(function () use ($request, $from) {
            $result = $this->walletService->transfer(
                Auth::id(),
                $request->user_id,
                $request->amount
            );


            $data = ['coins' => (string)$from->coin_balance, 'usd' => (string)$from->user_wallet_balance,];
            if ($result['status'] === 'success') {
                return Common::apiResponse(true, 'Transfer completed successfully', $data, 200);
            }

            return Common::apiResponse(false, $result['message'] ?? 'Transfer failed');
        });
    }
}
