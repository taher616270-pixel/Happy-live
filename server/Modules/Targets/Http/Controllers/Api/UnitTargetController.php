<?php

namespace Modules\Targets\Http\Controllers\Api;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\Targets\Services\Earnings\UnitTargetProgress;

class UnitTargetController extends Controller
{
    /**
     * The host's own unit counter - how many units they have completed and how far they are into the next one.
     *
     * The caller's OWN counter, always - $request->user(), never an id from the request. A host reads their own earnings and
     * nobody else's, which is the same rule agencyTargetDetails() is written around.
     */
    public function progress(Request $request, UnitTargetProgress $progress)
    {
        return Common::apiResponse(1, '', $progress->of($request->user()));
    }
}
