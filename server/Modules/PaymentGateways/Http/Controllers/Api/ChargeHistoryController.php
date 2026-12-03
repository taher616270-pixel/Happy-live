<?php

namespace Modules\PaymentGateways\Http\Controllers\Api;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\PaymentGateways\Http\Resources\ChargeRecievedInfoResource;
use Modules\PaymentGateways\Http\Resources\ChargeResource;
use Modules\PaymentGateways\Services\ChargeHistory;

class ChargeHistoryController extends Controller
{
    protected $chargeService;

    public function __construct(ChargeHistory $chargeService)
    {
        $this->chargeService = $chargeService;
    }

    public function chargeHistory(Request $request)
    {
        $userId = $request->user()->id;
        $charge = $this->chargeService->getChargeUserHistory($userId, $request->type, $request->by_date, 'host_agency');

        return Common::apiResponse(1, '', ChargeResource::collection($charge), 200);
    }



    public function userChargeCoins(Request $request)
    {
        return $this->userChargeCoinsII($request);
    }


    public function userChargeCoinsII(Request $request)
    {
        $userId = $request->user()->id;
        $searchKey = $request->search_key ?? null;
        $charge = $this->chargeService->getChargeUserHistory($userId, 'received', $request->by_date, 'host_agency', $searchKey);

        return Common::apiResponse(1, '', ChargeRecievedInfoResource::collection($charge), 200);
    }


}
