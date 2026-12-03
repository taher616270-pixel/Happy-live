<?php

namespace Modules\Mall\Http\Controllers\Api;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Modules\Mall\Http\Resources\WareResource;
use Illuminate\Http\Request;
use Modules\Mall\Services\MallService;
use App\Services\UserCounterServices;

/** The store's own endpoints: what is on sale of a kind, buying, sending as a gift, the best sellers. The kinds' extra lists are their add-ons'. */
class MallController extends Controller
{
    public function __construct(private MallService $mallService) {}

    public function index(Request $request)
    {
        $user = $request->user();
        (new UserCounterServices)->UpgradeDateForType($user, "mall");
        if (!$request->type) {
            return Common::apiResponse(false, 'type is required', null, 422);
        }

        $wares = $this->mallService->getWares($user->id, $request->type,);

        return Common::apiResponse(true, '', WareResource::collection($wares), 200);
    }

    public function buyWare(Request $request)
    {
        $user    = $request->user();
        $wareId = $request->ware_id;
        $quantity     = $request->qty ?: 1;
        return $this->mallService->buyWares($user, $wareId, $quantity);
    }

    public function sendWare(Request $request)
    {
        $user = $request->user();
        $toUserId = $request->to_id;


        $wareId = $request->ware_id;
        $quantity = $request->qty ?: 1;
        if (!$wareId || !$toUserId) return Common::apiResponse(0, 'missing params', null, 422);

        return $this->mallService->sendWare($user, $wareId, $toUserId, $quantity);
    }
}
