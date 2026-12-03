<?php

namespace Modules\VoiceRooms\Http\Controllers\Api\V1;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Modules\VoiceRooms\Http\Resources\Api\V1\ShowUserSettingResource;
use Modules\VoiceRooms\Support\RoomEffects;

/** POST change-room-effect: flips ONE of the caller's room-effect switches, named by `key`; the person flips only the registered effect switches. */
class RoomEffectController extends Controller
{
    public function flip(Request $request)
    {
        $validator = Validator::make($request->all(), ['key' => ['required', 'string', Rule::in(\App\Support\EffectSwitches::keys())]]);
        if ($validator->fails()) {
            return Common::apiResponse(false, __('api_responses.validation_error'), $validator->errors(), 422);
        }

        $setting = RoomEffects::flip((int) $request->user()->id, $request->key);

        return Common::apiResponse(1, __('voicerooms::api.updated_successfully'), new ShowUserSettingResource($setting));
    }
}
