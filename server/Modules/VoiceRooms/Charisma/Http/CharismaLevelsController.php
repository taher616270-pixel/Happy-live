<?php

namespace Modules\VoiceRooms\Charisma\Http;


use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Modules\VoiceRooms\Charisma\Http\CharismaLevelResource;
use Modules\VoiceRooms\Charisma\CharismaLevel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class CharismaLevelsController extends Controller
{


public function index(Request $request)
    {
        $charismaLevels = Cache::rememberForever('charisma_levels', function () {
            return CharismaLevel::orderBy('level', 'asc')->get();
        });

        return Common::apiResponse(true, 'success', CharismaLevelResource::collection($charismaLevels));
    }

}