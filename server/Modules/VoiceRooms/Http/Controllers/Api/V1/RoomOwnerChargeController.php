<?php

namespace Modules\VoiceRooms\Http\Controllers\Api\V1;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\Request;
use Modules\VoiceRooms\Services\RoomEarningsToCoins;

class RoomOwnerChargeController extends Controller
{
    protected $chargeService;

    public function __construct(RoomEarningsToCoins $chargeService)
    {
        $this->chargeService = $chargeService;
    }

    public function charge_co_for_owner(Request $request)
    {
        //done
        $user = $request->user();
        $count = $request->amount;
        $userUid = $request->id;
        //        if ($user->charge_status == 0) {
        //            return Common::apiResponse(0, __('voicerooms::api.freez_charge'), 404);
        //        }
        try {
            RoomEarningsToCoins::wholeDollars($count);
        } catch (Exception $e) {
            return Common::apiResponse(0, 'this value not allow', null, 422);
        }
        if (!$userUid) {
            return Common::apiResponse(0, __('api_responses.missing_params'), null, 404);
        }
        try {
            $this->chargeService->chargeCoinsFromOwner($count, $user->id, $userUid);
        } catch (Exception $e) {
            // #380: the service refuses with a bare Exception ON PURPOSE (its text is for the owner); any other class is an internal failure: logged, generic line
            if (get_class($e) !== Exception::class) {
                \Illuminate\Support\Facades\Log::error('RoomOwnerChargeController: an internal failure was not shown to the user', ['user_id' => $user->id, 'exception' => $e]);

                return Common::apiResponse(0, __('api_responses.something_went_wrong'), null, 422);
            }

            return Common::apiResponse(0, $e->getMessage(), null, 422);
        }


        return Common::apiResponse(true, 'Your recharge was successful');
    }


}
