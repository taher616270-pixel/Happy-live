<?php

namespace Modules\Mall\Http\Controllers\Api;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\Mall\Services\BagSections;

/** The sections features add to the bag (BagSections::offer). */
class BagSectionsController extends Controller
{
    public function index(Request $request)
    {
        return Common::apiResponse(1, '', BagSections::forUser($request->user()));
    }
}
