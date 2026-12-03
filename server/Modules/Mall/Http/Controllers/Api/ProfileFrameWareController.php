<?php

namespace Modules\Mall\Http\Controllers\Api;

use Modules\Mall\Services\WareService;
use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/** The profile frames the bag's profile-frame tab lists (GET profile-frame-wares). */
class ProfileFrameWareController extends Controller
{
    public function __construct(private WareService $wareService)
    {
    }

    public function index(Request $request)
    {
        $wares = $this->wareService->profile_frame_wares($request->page, $request->per_page);

        $wares->each(function ($ware) {
            $ware->half_image_profile = (bool) $ware->half_image_profile;
            $ware->makeHidden(['image_type1', 'profile_frame_type']);
        });
        return Common::apiResponse(1, '',  $wares);
    }
}
