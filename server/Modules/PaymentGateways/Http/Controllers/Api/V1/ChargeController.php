<?php

namespace Modules\PaymentGateways\Http\Controllers\Api\V1;

use Modules\PaymentGateways\Exceptions\AgencyWalletFrozenRefused;
use Modules\PaymentGateways\Exceptions\ChargePriceRefused;
use Modules\PaymentGateways\Helpers\ShippingAgencyHelper;
use Exception;
use App\Models\User;
use App\Helpers\Common;
use Modules\Wallet\Support\ChargeTotal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Facades\CustomNotification;
use App\Http\Controllers\Controller;
use Modules\PaymentGateways\Services\ChargeRepoService;
use Modules\PaymentGateways\Http\Resources\ChargeResourceforAgencyCharge;
use Illuminate\Support\Facades\Log;
use Modules\Wallet\Exceptions\NotInfMoneyException;
use Modules\Wallet\Support\Recharge\RechargeCommission;
use Throwable;


class ChargeController extends Controller
{

    protected $chargeService;

    public function __construct(ChargeRepoService $chargeService)
    {
        $this->chargeService = $chargeService;
    }


    public function chargeTo(Request $request)
    {
        $app_feature = \Cache::get('host_agency');
        if (!$app_feature) {
            throw new Exception(__('Agency Feature is Disabled, Contact the administration'));
        }

        $types = [
            'user' => [$this, 'chargeToUser'],
            'agency' => [$this, 'chargeToAgency']
        ];

        $type = $request->input('type');
        if ($type !== null && (! is_string($type) || ! isset($types[$type]))) {
            return Common::apiResponse(0, 'Type Not Found', null, 422);
        }
        $instance = $types[$type] ?? $types['agency'];

        if (!$instance) {
            return Common::apiResponse(0, 'Type Not Found', null, 400);
        }
        try {
            $data = call_user_func($instance, $request);
        } catch (Throwable $e) {
            // #380: chargeToUser()/chargeToAgency() already answer their own
            // failures with an apiResponse and never throw past their own
            // try/catch for a normal business refusal; anything that reaches
            // here instead (e.g. checkUserAgencyFrozen()'s early throw, or a
            // genuine DB/framework failure before either method's own
            // try/catch starts) needs the same safe-vs-internal distinction.
            if (get_class($e) === Exception::class || $e instanceof NotInfMoneyException || $e instanceof \Modules\PaymentGateways\Exceptions\ReceiverBalanceFull) {
                return Common::apiResponse(0, $e->getMessage(), null, 400);
            }

            Log::error('ChargeController::chargeTo: unhandled exception', [
                'user_id' => optional($request->user())->id,
                'class' => get_class($e),
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return Common::apiResponse(0, __('api_responses.something_went_wrong'), null, 400);
        }
        return $data;
    }

    /**
     * Live rates/limits for the "send" screen (self / user / shipping agency),
     * so the app can show "= X coins" before the user confirms. User comes
     * from the token only — no user_id/uid is accepted from the request.
     */
    public function chargeRates(Request $request)
    {
        $user = $request->user();

        // coins per 1 USD for each destination = the one coin price N x the conversion percent of the wallet (null: none set, the screen cannot quote it)
        $rateSelf = \Modules\Wallet\Support\ConvertRates::coinsPerUsd(\Modules\Wallet\Support\ConvertRates::SELF);
        $rateUser = \Modules\Wallet\Support\ConvertRates::coinsPerUsd(\Modules\Wallet\Support\ConvertRates::USER);
        $rateAgent = \Modules\Wallet\Support\ConvertRates::coinsPerUsd(\Modules\Wallet\Support\ConvertRates::AGENT);

        $data = [
            'rates' => [
                'self' => $rateSelf !== null ? (float) $rateSelf : null,
                'user' => $rateUser !== null ? (float) $rateUser : null,
                'agency' => $rateAgent !== null ? (float) $rateAgent : null,
            ],
            'enabled' => [
                'self' => (int) (Common::getSettingValue('charge_user_to_self') ?? 1) === 1,
                'user' => (int) (Common::getSettingValue('charge_user_to_user') ?? 1) === 1,
                'agency' => (int) (Common::getSettingValue('charge_user_to_agent') ?? 1) === 1,
            ],
            'minimums' => [
                'self' => \Modules\Wallet\Support\InternalTransferFloor::MIN_USD,
                'user' => \Modules\Wallet\Support\InternalTransferFloor::MIN_USD,
                'agency' => ShippingAgencyHelper::minWithdrawShipping(),
            ],
            'balance_usd' => (string) truncateAndTrim(round($user->salary, 2)),
        ];

        return Common::apiResponse(1, '', $data, 200);
    }

    public function chargeToUser(Request $request)
    {
        $stop_all_charge = Common::stopSwitch('stop_charge') ? 1 : 0;
        if ($stop_all_charge === 1) {
            return Common::apiResponse(0, __('paymentgateways::api_responses.freeze_charge_settings'), null, 404);
        }
        $toId = $request->to_id;
        $from = $request->user();
        if (!ChargeRepoService::isUserId($toId)) return Common::apiResponse(0, __('api_responses.missing_params'), null, 422);
        $to = User::find((int) $toId);
        if (!$to) return Common::apiResponse(0, __('user not found'), null, 400);

        if ($from->id == $to->id) {
            $charge_user_to_self = (int) (Common::getSettingValue('charge_user_to_self') ?? 1);
            if ($charge_user_to_self !== 1) {
                return Common::apiResponse(0, __('paymentgateways::api_responses.charge_to_self_disabled'), null, 403);
            }
            $destination = \Modules\Wallet\Support\ConvertRates::SELF;
        } else {
            $charge_user_to_user = (int) (Common::getSettingValue('charge_user_to_user') ?? 1);
            if ($charge_user_to_user !== 1) {
                return Common::apiResponse(0, __('paymentgateways::api_responses.charge_user_to_user_disabled'), null, 403);
            }
            $destination = \Modules\Wallet\Support\ConvertRates::USER;
        }

        if (self::transferBlocked($from)) {
            return Common::apiResponse(0, __('paymentgateways::api_responses.freeze_transfer_charger'), null, 404);
        }

        // ShippingAgencyHelper::assertOwnerNotFrozen($from);

        if (self::transferBlocked($to)) {
            return Common::apiResponse(0, __('paymentgateways::api_responses.freeze_transfer_receiver'), null, 404);
        }

        $usd = floatval($request->usd);

        if ($usd <= 0) {
            return Common::apiResponse(0, __('paymentgateways::api_responses.invalid_amount'), null, 422);
        }

        if (!$usd)  return Common::apiResponse(0, __('paymentgateways::api_responses.requested_data_not_found'), null, 404);

        // Fixed $1 floor for self/user transfers (owner decision 2026-08-31),
        // replacing the removed limit_daily_withdrawal gate above. Shipping
        // agency transfers keep their own floor: ShippingAgencyHelper::minWithdrawShipping().
        if ($usd < \Modules\Wallet\Support\InternalTransferFloor::MIN_USD) {
            return Common::apiResponse(0, __('paymentgateways::api_responses.min_withdrawal_amount', ['amount' => \Modules\Wallet\Support\InternalTransferFloor::MIN_USD]), null, 422);
        }

        // The one price: coins = usd x N x the conversion percent of the destination (the wallet's ConvertRates). No percent set = no price: refused, never a default.
        // The dollars are whole cents from here on: the price, the balance test, the cut, the row and the notice all use this one figure. The service prices again
        // inside the transaction, after the sender's row is locked; this one only judges, so a refusal keeps its words.
        $dollars = bcadd(sprintf('%.10F', $usd), '0', 2);
        $priced = \Modules\Wallet\Support\ConvertRates::coinsForUsd($dollars, $destination);

        if ($priced === null) {
            Log::warning("ChargeToUser: no conversion percent for {$destination}, blocking charge from user {$from->id} to {$to->id}");
            return Common::apiResponse(0, __('paymentgateways::api_responses.service_unavailable'), null, 422);
        }
        $coins = $priced['coins'];
        if ($coins < 1) {
            return Common::apiResponse(0, __('paymentgateways::api_responses.invalid_amount'), null, 422);
        }

        $totalSalary = $from->salary;
        if (bccomp(sprintf('%.10F', (float) $totalSalary), $dollars, 2) < 0) {
            return Common::apiResponse(0, __('wallet::api_responses.insufficient_balance'), null, 407);
        }
        DB::beginTransaction();
        try {

            $coins = $this->chargeService->chargeTo($from, $to, $dollars)['coins'];
            $data = ['coins' => (string)$from->coin_balance, 'usd' => (string)$from->salary,];

            DB::commit();

            $title = 'Coins Received';
            $body = 'You have received :coins coins (equivalent to :usd USD) from :sender.';

            CustomNotification::sendTranslated(
                $to,
                $title,
                $body,
                ['coins' => $coins, 'usd' => $dollars, 'sender' => $from->name],
            );

            return Common::apiResponse(1, 'success', $data, 201);
        } catch (Exception $exception) {
            DB::rollBack();
            // #380: a refusal the services throw ON PURPOSE (a bare Exception or one of the classes below, their text is for the user) is shown;
            // anything else (a QueryException, a TypeError wrapped...) is logged and the user reads the generic translated line
            if (get_class($exception) === Exception::class || $exception instanceof NotInfMoneyException || $exception instanceof ChargePriceRefused
                || $exception instanceof AgencyWalletFrozenRefused || $exception instanceof \Modules\PaymentGateways\Exceptions\ReceiverBalanceFull) {
                return Common::apiResponse(0, $exception->getMessage(), null, 400);
            }
            Log::error('ChargeController: an internal failure was not shown to the user', ['user_id' => $from->id, 'exception' => $exception]);

            return Common::apiResponse(0, __('api_responses.something_went_wrong'), null, 400);
        }
    }




    public function chargeToAgency(Request $request)
    {
        $stop_all_charge = Common::stopSwitch('stop_charge') ? 1 : 0;
        if ($stop_all_charge === 1) {
            return Common::apiResponse(0, __('paymentgateways::api_responses.freez_charge'), null, 404);
        }

        // Check if user to charging agent transfer is enabled
        $charge_user_to_agent = (int) (Common::getSettingValue('charge_user_to_agent') ?? 1);
        if ($charge_user_to_agent !== 1) {
            return Common::apiResponse(0, __('paymentgateways::api_responses.charge_user_to_agent_disabled'), null, 403);
        }

        $toId = $request->to_id;
        $from = $request->user();

        if (self::transferBlocked($from)) {
            return Common::apiResponse(0, __('paymentgateways::api_responses.freeze_transfer_charger'), null, 404);
        }
        Log::info("ChargeToAgency: User {$from->id} is trying to charge agency {$toId} with amount {$request->amount}");
        if (ShippingAgencyHelper::ownerIsFrozen($from)) {
            return Common::apiResponse(0, __('paymentgateways::api_responses.frozen_agency_by_admin'), null, 403);
        }
        Log::info("ChargeToAgency: User {$from->id} passed agency frozen check");
        $to = ShippingAgencyHelper::search($toId);
        if (!$to) return Common::apiResponse(0, __('paymentgateways::api_responses.agency_not_found'), null, 422);

        if ($to->is_frozen == 1) {
            return Common::apiResponse(0, __('paymentgateways::api_responses.frozen_agency'), null, 404);
        }



        $usd = floatval($request->usd);

        if ($usd <= 0) {
            return Common::apiResponse(0, __('paymentgateways::api_responses.invalid_amount'), null, 422);
        }

        if (!$usd || !$to) {
            return Common::apiResponse(0, __('paymentgateways::api_responses.requested_data_not_found'), null, 404);
        }
        // Separate, stricter floor for the shipping-agency withdrawal method only
        // (distinct from the platform-wide limit_daily_withdrawal). Null => unset
        // => no extra minimum, so behavior is preserved until an owner sets one.
        $minShipping = ShippingAgencyHelper::minWithdrawShipping();
        if ($minShipping !== null && $usd < $minShipping) {
            return Common::apiResponse(0, __('paymentgateways::api_responses.min_withdraw_shipping_amount', ['amount' => $minShipping]), null, 422);
        }
        // The one price: coins = usd x N x the agency conversion percent. No percent set = no price: refused, never a default.
        $dollars = bcadd(sprintf('%.10F', $usd), '0', 2);
        $priced = \Modules\Wallet\Support\ConvertRates::coinsForUsd($dollars, \Modules\Wallet\Support\ConvertRates::AGENT);

        if ($priced === null) {
            Log::warning("ChargeToAgency: no conversion percent for the agency destination, blocking charge from user {$from->id} to agency {$to->id}");
            return Common::apiResponse(0, __('paymentgateways::api_responses.service_unavailable'), null, 422);
        }
        $coins = $priced['coins'];
        if ($coins < 1) {
            return Common::apiResponse(0, __('paymentgateways::api_responses.invalid_amount'), null, 422);
        }
        $totalSalary = $from->salary;
        if (bccomp(sprintf('%.10F', (float) $totalSalary), $dollars, 2) < 0) {
            return Common::apiResponse(0, __('wallet::api_responses.insufficient_balance'), null, 407);
        }
        DB::beginTransaction();
        try {
            $cost = $this->chargeService->chargeToAgency($from, $to, $dollars)['cost'];

            $data = ['coins' => (string)$from->coin_balance, 'usd' => (string)$from->salary,];
            app(\Modules\PaymentGateways\Services\HostSalaryNotifier::class)->hostSalary($to, $from, (float) $cost);
            DB::commit();
            return Common::apiResponse(1, 'success', $data, 201);
        } catch (Exception $exception) {
            DB::rollBack();
            // #380: a refusal the services throw ON PURPOSE (a bare Exception or one of the classes below, their text is for the user) is shown;
            // anything else (a QueryException, a TypeError wrapped...) is logged and the user reads the generic translated line
            if (get_class($exception) === Exception::class || $exception instanceof NotInfMoneyException || $exception instanceof ChargePriceRefused
                || $exception instanceof AgencyWalletFrozenRefused || $exception instanceof \Modules\PaymentGateways\Exceptions\ReceiverBalanceFull) {
                return Common::apiResponse(0, $exception->getMessage(), null, 400);
            }
            Log::error('ChargeController: an internal failure was not shown to the user', ['user_id' => $from->id, 'exception' => $exception]);

            return Common::apiResponse(0, __('api_responses.something_went_wrong'), null, 400);
        }
    }



    /**
     * The old door of the charge agent (the apps in the stores still call it): coins of his agency to a person, him included. The same execution and the same
     * guards as the agency's transfer to a person (chargeFromAgencyToAnother, type user): the stop switch, the agent-to-user switch, the frozen agency, the
     * agency's coins judged under its lock. The answer keeps its keys: `coins` is the owner's own coins, `usd` his dollars.
     */
    public function sendMoneyFoeHost(Request $request)
    {
        if (Common::stopSwitch('stop_charge')) {
            return Common::apiResponse(0, __('paymentgateways::api_responses.freeze_charge_settings'), null, 404);
        }
        if ((int) (Common::getSettingValue('charge_agent_to_user') ?? 1) !== 1) {
            return Common::apiResponse(0, __('paymentgateways::api_responses.charge_agent_to_user_disabled'), null, 403);
        }

        $user = $request->user();


        if (ShippingAgencyHelper::ownerIsFrozen($user)) {
            return Common::apiResponse(0, __('paymentgateways::api_responses.frozen_agency_by_admin'), null, 403);
        }

        $count = $request->amount;
        $toUserId = $request->input('to_user_id');

        if ($count < 0 || !is_numeric($count)) {
            return Common::apiResponse(0, 'this value not allow', null, 422);
        }
        if (!ChargeRepoService::isUserId($toUserId)) {
            return Common::apiResponse(0, __('api_responses.missing_params'), null, 422);
        }

        try {
            // the agency's coins are judged under its lock in the service; the commission and the charge level are booked there, after the commit
            $this->chargeService->sendMoney($user, $toUserId, $count);
        } catch (Throwable $e) {
            return $this->chargeFailedResponse($e, 'sendMoneyFoeHost', $user->id);
        }

        // The charge is committed from here on: nothing below may answer "failed", or the user sends it again.
        $data = ['coins' => (string) (int) User::query()->whereKey($user->id)->value('coin_balance'), 'usd' => (string) $user->salary];
        return Common::apiResponse(1, 'your recharge was successful', $data, 200);
    }

    public function chargeCoForUsersHistory(Request $request)
    {
        $userId = $request->user()->id;
        if (!$request->type) return Common::apiResponse(0, 'missing params', null, 422);
        $charge = $this->chargeService->getChargeUserHistory(userId: $userId, type: $request->type, chargeType: 'agency');
        return Common::apiResponse(1, '', ChargeResourceforAgencyCharge::collection($charge), 200);
    }


    public function ChargeDollarForOwner(Request $request)
    {
        $app_feature = \Cache::get('host_agency');
        if (!$app_feature) {
            throw new Exception(__('Agency Feature is Disabled, Contact the administration'));
        }
        $stop_all_charge = Common::stopSwitch('stop_charge') ? 1 : 0;
        if ($stop_all_charge === 1) {
            return Common::apiResponse(0, __('paymentgateways::api_responses.freeze_charge_settings'), null, 404);
        }


        $types = [
            'user' => [$this, 'ChargeDollarForOwner_to_users'],
            'agency' => [$this, 'ChargeDollarForOwner_to_agency']
        ];

        $type = $request->input('type');
        if ($type !== null && (! is_string($type) || ! isset($types[$type]))) {
            return Common::apiResponse(0, 'Type Not Found', null, 422);
        }
        $instance = $types[$type] ?? $types['user'];
        if (!$instance) {
            return Common::apiResponse(0, 'Type Not Found', null, 400);
        }

        $data = call_user_func($instance, $request);
        return $data;
    }


    public function ChargeDollarForOwner_to_users(Request $request)
    {
        //done
        //        return Common::apiResponse(0, 'try again');
        $user = $request->user();
        if (self::transferBlocked($user)) return Common::apiResponse(false, __('Transfer earnings has been disabled!'), null, 407);

        if (ShippingAgencyHelper::ownerIsFrozen($user)) {
            return Common::apiResponse(0, __('paymentgateways::api_responses.frozen_agency_by_admin'), null, 403);
        }

        $count = $request->amount;
        $toUserId = $request->id;
        // if ($user->earnings_transfer_enabled == 1) {
        //     return Common::apiResponse(0, __('paymentgateways::api.freez_charge'), 404);
        // }
        if ($count < 0 || !is_numeric($count)) {
            return Common::apiResponse(0, 'this value not allow', null, 422);
        }
        if (!$toUserId || !$count) {
            return Common::apiResponse(0, __('api_responses.missing_params'), null, 404);
        }
        if (!ChargeRepoService::isUserId($toUserId)) {
            return Common::apiResponse(0, __('api_responses.missing_params'), null, 422);
        }

        // the admin's switches of a transfer of dollars to coins hold for the agency's wallet as for every other wallet (chargeToUser, the BD's): to himself, to a user
        if ((int) $toUserId === (int) $user->id) {
            if ((int) (Common::getSettingValue('charge_user_to_self') ?? 1) !== 1) {
                return Common::apiResponse(0, __('paymentgateways::api_responses.charge_to_self_disabled'), null, 403);
            }
        } elseif ((int) (Common::getSettingValue('charge_user_to_user') ?? 1) !== 1) {
            return Common::apiResponse(0, __('paymentgateways::api_responses.charge_user_to_user_disabled'), null, 403);
        }

        // Fixed $1 floor for user-type dollar transfers (owner decision
        // 2026-08-31), mirroring chargeToUser. Replaces the removed
        // limit_daily_withdrawal gate previously enforced in ChargeDollarForOwner().
        if ((float) $count < \Modules\Wallet\Support\InternalTransferFloor::MIN_USD) {
            return Common::apiResponse(0, __('paymentgateways::api_responses.min_withdrawal_amount', ['amount' => \Modules\Wallet\Support\InternalTransferFloor::MIN_USD]), null, 422);
        }

        try {
            [$receiver, $amount, $salary, $chargeId] = $this->chargeService->chargeDollarForOwner($user, $toUserId, $count);
        } catch (Throwable $e) {
            return $this->chargeFailedResponse($e, 'ChargeDollarForOwner_to_users', $user->id, 400);
        }

        // The charge is committed from here on: nothing below may answer "failed",
        // or the user sends it again.
        // resolving the port is inside the guard too: whatever goes wrong with the commission is logged and the committed charge still answers success
        $this->afterCommittedCharge($chargeId, function () use ($receiver, $amount, $chargeId) {
            app(RechargeCommission::class)->dispatchForCharge($receiver->id, $amount, $chargeId, RechargeCommission::SOURCE_DOLLAR_TRANSFER);
        });
        $this->afterCommittedCharge($chargeId, function () use ($receiver, $amount) {
            ChargeTotal::add($receiver->id, $amount);
        });
        $this->afterCommittedCharge($chargeId, function () use ($receiver, $amount, $user) {
            CustomNotification::sendTranslated(
                $receiver,
                'Balance Recharged',
                'Your balance has been recharged with :usd coins by :name.',
                ['usd' => $amount, 'name' => $user->name,]
            );
        });

        $data = ['coins' => (string)$user->coin_balance, 'usd' => (string)$salary,];
        return Common::apiResponse(1, 'Your recharge was successful', $data, 200);
    }

    /**
     * Business refusals are thrown as a bare Exception (or NotInfMoneyException)
     * carrying a sentence meant for the user. Anything else - a QueryException, a
     * RuntimeException from a wallet - is internal: logged here, never shown.
     */
    private function chargeFailedResponse(Throwable $e, string $operation, int $userId, $data = null)
    {
        if ($e instanceof AgencyWalletFrozenRefused) {
            return Common::apiResponse(0, $e->getMessage(), null, 403);
        }

        if (get_class($e) === Exception::class || $e instanceof NotInfMoneyException || $e instanceof \Modules\PaymentGateways\Exceptions\ReceiverBalanceFull) {
            return Common::apiResponse(0, $e->getMessage(), $data);
        }

        Log::error("{$operation}: charge failed", [
            'user_id' => $userId,
            'class' => get_class($e),
            'error' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
        ]);

        return Common::apiResponse(0, __('api_responses.something_went_wrong'), $data);
    }

    private function afterCommittedCharge(int $chargeId, callable $step): void
    {
        try {
            $step();
        } catch (Throwable $e) {
            Log::error('Post-commit charge step failed; the committed charge stands', [
                'charge_id' => $chargeId,
                'class' => get_class($e),
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
        }
    }


    public function ChargeDollarForOwner_to_agency(Request $request)
    {
        //done
        //        return Common::apiResponse(0, 'try again');
        $user = $request->user();
        if (self::transferBlocked($user)) return Common::apiResponse(false, __('Transfer earnings has been disabled!'), null, 407);

        if (ShippingAgencyHelper::ownerIsFrozen($user)) {
            return Common::apiResponse(0, __('paymentgateways::api_responses.frozen_agency_by_admin'), null, 403);
        }

        $count = $request->amount;
        $userUid = $request->id;
        // if ($user->earnings_transfer_enabled == 1) {
        //     return Common::apiResponse(0, __('paymentgateways::api.freez_charge'), 404);
        // }

        if ($count < 0 || !is_numeric($count)) {
            return Common::apiResponse(0, 'this value not allow', null, 422);
        }
        if (!$userUid || !$count) {
            return Common::apiResponse(0, __('api_responses.missing_params'), null, 404);
        }
        // the admin's switch of a transfer of dollars to a charge agency holds for the agency's wallet as for every other wallet (chargeToAgency, the BD's)
        if ((int) (Common::getSettingValue('charge_user_to_agent') ?? 1) !== 1) {
            return Common::apiResponse(0, __('paymentgateways::api_responses.charge_user_to_agent_disabled'), null, 403);
        }
        $receiver = ShippingAgencyHelper::search($userUid);
        if ($receiver == false) return Common::apiResponse(0, 'this  not found', null, 422);

        if ($receiver->is_frozen == 1) {
            return Common::apiResponse(0, __('paymentgateways::api_responses.frozen_agency'), null, 404);
        }



        try {
            [$receiver, $amount, $salary] = $this->chargeService->chargeDollarForOwner_to_agency($user, $userUid, $count);

            $data = ['coins' => (string)$user->coin_balance, 'usd' => (string)$salary,];
            return Common::apiResponse(1, 'Your recharge was successful', $data, 200);
        } catch (Throwable $e) {
            // #380: a bare Exception here is a deliberate, safe, user-facing
            // refusal (already checked/thrown above and in the service). Anything
            // else (RuntimeException, QueryException, ...) is internal and must
            // not reach the client - same distinction as chargeFailedResponse().
            if ($e instanceof AgencyWalletFrozenRefused) {
                return Common::apiResponse(0, $e->getMessage(), null, 403);
            }

            if (get_class($e) === Exception::class || $e instanceof NotInfMoneyException || $e instanceof \Modules\PaymentGateways\Exceptions\ReceiverBalanceFull) {
                return Common::apiResponse(0, $e->getMessage(), null, 400);
            }

            Log::error('ChargeDollarForOwner_to_agency: charge failed', [
                'user_id' => $user->id,
                'class' => get_class($e),
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return Common::apiResponse(0, __('api_responses.something_went_wrong'), null, 400);
        }
    }

    public function chargeDollarHistory(Request $request)
    {

        $userId = $request->user()->id;
        if (!$request->type) return Common::apiResponse(0, 'missing params', null, 422);
        $charge = $this->chargeService->getChargeUserHistory(userId: $userId, type: $request->type, chargeType: 'host_agency');
        return Common::apiResponse(1, '', ChargeResourceforAgencyCharge::collection($charge), 200);
    }

    public function getUserAgency(Request $request)
    {
        $data = $this->chargeService->userAgencySearch($request);
        return Common::apiResponse(1, '', $data, 200);
    }



    public function chargeFromAgencyToAnother(Request $request)
    {
        // #1045 P2-2: the global stop_charge switch freezes every charge door; this agency -> user/agency door was the one that kept paying.
        if (Common::stopSwitch('stop_charge')) {
            return Common::apiResponse(0, __('paymentgateways::api_responses.freeze_charge_settings'), null, 404);
        }
        // the door the money takes is named by a string, user or agency, exactly: JSON true, 1, "1" or an array matched `== 'user'` / the switch's first case and skipped the switch of the other door
        $type = $request->input('type');
        if (! is_string($type) || ! in_array($type, ['user', 'agency'], true)) {
            return Common::apiResponse(0, 'Type Not Found', null, 422);
        }
        $from = $request->user();
        if (!$request->id || !$request->amount) return Common::apiResponse(false, __('api_responses.missing_params'));
        if ($request->amount < 0) return Common::apiResponse(false, __('paymentgateways::api_responses.invalid_amount'));

        $toUser = null;
        $to = null;

        if ($type === 'user') {
            if (!ChargeRepoService::isUserId($request->id)) {
                return Common::apiResponse(false, __('api_responses.missing_params'), null, 422);
            }
            $toUser = User::find((int) $request->id);
            if (!$toUser) {
                return Common::apiResponse(false, __('paymentgateways::api_responses.user_not_found'));
            }
        }

        if ($type === 'agency') {
            $to = ShippingAgencyHelper::search($request->id);
            if (!$to) {
                return Common::apiResponse(false, __('paymentgateways::api_responses.agency_not_found'));
            }
        }

        if ($type === 'user') {
            $charge_agent_to_user = (int) (Common::getSettingValue('charge_agent_to_user') ?? 1);
            if ($charge_agent_to_user !== 1) {
                return Common::apiResponse(0, __('paymentgateways::api_responses.charge_agent_to_user_disabled'), null, 403);
            }
        } elseif ($type === 'agency') {
            $charge_agent_to_agent = (int) (Common::getSettingValue('charge_agent_to_agent') ?? 1);
            if ($charge_agent_to_agent !== 1) {
                return Common::apiResponse(0, __('paymentgateways::api_responses.charge_agent_to_agent_disabled'), null, 403);
            }
        }


        try {
            $this->chargeService->chargeAgencyToAnother($from, $request);

            return Common::apiResponse(1, 'your recharge was successful', null, 200);
        } catch (Throwable $e) {
            if (get_class($e) === Exception::class || $e instanceof NotInfMoneyException || $e instanceof \Modules\PaymentGateways\Exceptions\ReceiverBalanceFull) {
                return Common::apiResponse(0, $e->getMessage());
            }

            Log::error('ChargeController::chargeFromAgencyToAnother: charge failed', [
                'user_id' => $from->id,
                'class' => get_class($e),
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return Common::apiResponse(0, __('api_responses.something_went_wrong'));
        }
    }

    /**
     * users.earnings_transfer_enabled: 1 = this user's transfers are blocked. A row that does not carry the column (the column is missing,
     * or the query did not select it) is blocked too: with no answer nobody moves money.
     */
    private static function transferBlocked($user): bool
    {
        return \Modules\PaymentGateways\Support\EarningsTransfer::blocked($user);
    }
}
