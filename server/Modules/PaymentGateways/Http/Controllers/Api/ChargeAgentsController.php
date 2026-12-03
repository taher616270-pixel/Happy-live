<?php

namespace Modules\PaymentGateways\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Modules\PaymentGateways\Services\FilterChargeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The charging side's read that used to sit in the base Api\V1\UserController: who can be picked as the other
 * party of a charge (`charges`; the admin panel's charge filters ask it too). Same middleware, input and reply
 * as before; only the owner of the code changed.
 */
class ChargeAgentsController extends Controller
{
    public function charges(Request $request): JsonResponse
    {
        $type = $request->type;
        $key = $request->q;
        if (! is_string($key) && $key !== null) {
            $key = null;
        }
        $perPage = 10;
        // page is a whole number from 1; an array, text, 1e99 or 0 is page 1 (the service types it int)
        $currentPage = filter_var($request->input('page'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'default' => 1]]);

        $filterCharges = (new FilterChargeService($perPage, $currentPage))->result($type, $key);

        if (! $filterCharges) {
            return response()->json(['message' => 'Invalid type'], 400);
        }

        return response()->json($filterCharges);
    }
}
