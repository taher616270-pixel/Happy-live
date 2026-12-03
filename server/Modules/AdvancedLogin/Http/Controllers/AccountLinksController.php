<?php

declare(strict_types=1);

namespace Modules\AdvancedLogin\Http\Controllers;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\AdvancedLogin\Services\AccountLinks;

class AccountLinksController extends Controller
{
    /** The signed-in person's own links; there is no id in the request, so no one else's can be asked for. */
    public function index(Request $request, AccountLinks $links): JsonResponse
    {
        return Common::apiResponse(true, '', $links->for($request->user()), 200);
    }
}
