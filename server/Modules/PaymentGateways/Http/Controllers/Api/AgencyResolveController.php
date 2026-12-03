<?php

namespace Modules\PaymentGateways\Http\Controllers\Api;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\PaymentGateways\Services\AgencyResolveService;

/** What the typed ID on the transfer screen is: the agent himself, a person, or a charging agency. A miss is one answer whatever the reason. */
class AgencyResolveController extends Controller
{
    public function __construct(private readonly AgencyResolveService $resolver)
    {
    }

    public function resolve(Request $request): JsonResponse
    {
        $typed = $request->query('q');
        $matches = is_string($typed) ? $this->resolver->resolve($request->user(), $typed) : [];
        if ($matches === []) {
            return Common::apiResponse(0, __('paymentgateways::api_responses.agency_resolve_not_found'), null, 404);
        }

        return Common::apiResponse(1, '', ['kind' => count($matches) === 1 ? $matches[0]['kind'] : 'many', 'matches' => $matches]);
    }
}
