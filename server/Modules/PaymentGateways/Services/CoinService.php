<?php

namespace Modules\PaymentGateways\Services;

use Modules\PaymentGateways\Entities\ShippingAgency;
use Exception;
use App\Helpers\Common;
use Illuminate\Support\Facades\Auth;
use Modules\PaymentGateways\Repositories\CoinRepository;
use Modules\Wallet\Repositories\CoinLogRepository;
use Modules\PaymentGateways\Repositories\PaymentCoinRepository;
use Illuminate\Support\Facades\Log;

class CoinService
{
    public function __construct(
        private readonly GatewayRegistry $gateways,
        private readonly CoinRepository $coinRepository,
        private readonly CoinLogRepository $coinLogRepository,
        private readonly PaymentCoinRepository $paymentCoinRepository,

    ) {}

    public function coinsList()
    {
        return $this->coinRepository->allCoins();
    }
    public function buyCoins($request)
    {
        $coin = $this->coinRepository->findById($request->coin_id);
        if (!$coin) return Common::apiResponse(0, 'not found', null, 404);
        $paymentMethod = $coin->paymentCoin->type;
        $userType = $coin->paymentCoin->package_type;
        // a charging agency gets coins by a transfer the admin approves (AgencyTopupService), never by a gateway on its own (owner 2026-11-18)
        if ($userType === 'shipping_agency') {
            return Common::apiResponse(0, 'un supported payment gateway', null, 400);
        }

        $user = $this->resolveCharger($request, $userType);
        // no agency for this account, or a package type nobody sells: the answer is already made (404 / 422), not a "problem, try again" 400
        if ($user instanceof \Symfony\Component\HttpFoundation\Response) {
            return $user;
        }

        // a gateway nobody installed, or whose add-on switch is closed, takes no new purchase and leaves no pending order behind
        $driver = $this->gateways->open($paymentMethod);
        // not offered (the driver says so), the gateway switched off in the panel, or the package itself off: hidden from the list, so also not sold by id
        if ($driver === null || ! $driver->offered() || ! $coin->paymentCoin->status || ! $coin->isOpen()) {
            return Common::apiResponse(0, 'un supported payment gateway', null, 400);
        }

        $trx = rand(111111111111111111, 999999999999999999);
        try {
            $dataCoinLog = [
                'paid_usd' => $coin->usd,
                'obtained_coins' => $coin->coin,
                'user_id' => $user->id,
                'method' => $paymentMethod,
                'trx' => $trx,
                'status' => 0,
                'coin_id' => $request->coin_id,
                'user_type' => $user->getMorphClass(),
            ];
            $log = $this->coinLogRepository->create($dataCoinLog);

            $answer = $driver->begin($request, $coin, $log, $user);
            if ($answer === null) {
                // a gateway that starts nothing here leaves no pending order behind
                $log->delete();

                return Common::apiResponse(0, 'un supported payment gateway', null, 400);
            }

            return $answer;
        } catch (Exception $exception) {
            // $exception->getMessage() used to
            // reach the client directly - a gateway/internal exception here
            // can carry Stripe/Codapay account or config detail that is
            // nobody's business but ours. Status stays 400 unchanged; only
            // the message text and the added log line are new.
            Log::error('CoinService::buyCoins failed', [
                'exception' => $exception->getMessage(),
                'coin_id'   => $request->coin_id ?? null,
                'user_id'   => $user->id ?? null,
            ]);

            return Common::apiResponse(0, __('paymentgateways::api.problem_try_again'), null, 400);
        }
    }

    private function resolveCharger($request, string $userType)
    {
        switch ($userType) {
            case 'user':
                return $request->user();

            case 'shipping_agency':
                $charger = ShippingAgency::where('app_owner_id', Auth::id())->first();
                if (!$charger) {
                    return Common::apiResponse(0, 'Shipping agency not found', null, 404);
                }
                // a frozen agency buys no balance (owner decision 2026-11-11, as it sells and transfers none)
                if ((int) $charger->is_frozen === 1) {
                    return Common::apiResponse(0, __('paymentgateways::api_responses.frozen_agency'), null, 422);
                }
                return $charger;

            default:
                return Common::apiResponse(0, 'Invalid type', null, 422);
        }
    }

    public function paymentCoin($type)
    {
        return $this->paymentCoinRepository->index($type);
    }
}
