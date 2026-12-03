<?php

namespace Modules\PaymentGateways\Http\Controllers\Api;

use App\Helpers\Common;
use Modules\PaymentGateways\Entities\ShippingAgency;
use App\Http\Controllers\Controller;
use Modules\PaymentGateways\Http\Resources\ChargeResourceforAgencyCharge;
use Modules\Wallet\Entities\Charge;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\PaymentGateways\Entities\ChargeCountry;
use Modules\PaymentGateways\Http\Resources\ChargeAgentResource;
use Modules\PaymentGateways\Http\Resources\ChargeCountryResource;

class ChargeAgentLookupsController extends Controller
{


    public function chargeCoForUserHistory(Request $request)
    {
        $usrAuth = $request->user();
        $agency = $usrAuth->shippingAgency;
        $search = $request->search;
        $type = $request->type ?? null;
        if (!$type) {
            return Common::apiResponse(0, __("type not found"));
        }
        // sent or received exactly: any other type skipped both filters and listed every agency's charges
        if (! is_string($type) || ! in_array($type, ['sent', 'received'], true)) {
            return Common::apiResponse(0, __("type not found"), null, 422);
        }
        if (!$agency) {
            return Common::apiResponse(0, __("paymentgateways::api_responses.agency"));
        }
        $data = Charge::query();
                        //  where('is_used_transferred', false)
                        // ->where("charger_type", 'agency')
                        // ->where("charger_id", $agency->id);

        $data = $data->when($type == 'sent', function ($q) use ($search, $agency) {
            $q->where("charger_id", $agency->id)
              ->where('charger_type',  'agency')

              ->with('receiverUser','receiveragency');

        })
        ->when($type == 'received', function ($q) use ($search, $agency) {
            $q->where('user_id', $agency->id)->where('user_type','agency')
            //   ->whereHas('sender', function ($q2) use ($search) {
            //       $q2->fitterByUid($search);
            //   });
            ->with('senderUser','senderShippingAgency','senderAgency','admin','regionAccount','subRegionAccount','countryAccount','subCountryAccount','bd');

        })->orderByDesc('id')->paginate();

        return Common::apiResponse(1, '', ChargeResourceforAgencyCharge::collection($data), 200);
    }
    public function searchAgent(Request $request): JsonResponse
    {
        // a charging agent sells to anybody (owner 2026-11-16): no country and no panel payment method narrows the list; each card carries the agent's own payment
        // methods, read once for the whole page
        $agencies = ShippingAgency::with('owner', 'paymentMethods')->withCount('senderCharges')->whereHas('owner', fn($query) => $query->where('appear_charger_agency', 1))
            ->orderByDesc('sender_charges_count')
            ->paginate(10);
        return Common::apiResponse(true, 'agencies', ChargeAgentResource::collection($agencies));
    }

    public function charge_country()
    {
        $resulty = ChargeCountry::with("country")->get();

        return Common::apiResponse(1, '', ChargeCountryResource::collection($resulty));
    }
}
