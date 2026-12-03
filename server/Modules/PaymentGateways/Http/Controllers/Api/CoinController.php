<?php

namespace Modules\PaymentGateways\Http\Controllers\Api;

use Modules\PaymentGateways\Http\Resources\PaymentCoinResource;
use Exception;
use App\Helpers\Common;
use Illuminate\Http\Request;
use Modules\PaymentGateways\Services\CoinService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\Controller;

class CoinController extends Controller
{
    public function __construct(private CoinService $coinService) {}

    public function coinList(Request $request)
    {
        $user = $request->user();
        $data = $this->coinService->coinsList();
        return Common::apiResponse(1, (string) $user->coin_balance, $data, 200);
    }

    public function buyCoins(Request $request)
    {
        if (!$request->coin_id) return Common::apiResponse(0, 'missing param', null, 422);
        

        try {
            return  $this->coinService->buyCoins( $request );
        } catch (Exception $exception) {
            DB::rollBack();
            // same leak as CoinService::
            // buyCoins()'s own catch (fixed alongside this one) - this outer
            // catch is the actual HTTP response boundary for anything that
            // escapes the service call, so it needs the same fix
            // independently. Status stays 400 unchanged.
            Log::error('CoinController::buyCoins failed', [
                'exception' => $exception->getMessage(),
                'coin_id'   => $request->coin_id,
                'user_id'   => optional($request->user())->id,
            ]);

            return Common::apiResponse(0, __('paymentgateways::api.problem_try_again'), null, 400);
        }
    }


    public function paymentCoin(Request $request)
    {
        $type = $request->type ?? 'user';
        if (! is_string($type) || ! in_array($type, ['user', 'shipping', 'shipping_agency'], true)) {
            return Common::apiResponse(0, 'Type Not Found', null, 422);
        }

        if ($type === 'shipping') {
            $type = 'shipping_agency';
        }
        $data =  $this->coinService->paymentCoin($type);
        return Common::apiResponse(1, '',  PaymentCoinResource::collection($data));
    }
}
