<?php

namespace Modules\PaymentGateways\Http\Resources;

use App\Http\Resources\Api\V1\MiniUserResource;
use App\Support\FeatureModels;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The charge agency as GET /api/agencies/get-info/{agency?} and POST /api/agencies/update-info return it. The app's two screens read it:
 *
 *   no id   the OWNER's screen (balance, name, image, phone, the countries and gateways he edits): everything below.
 *   with id a VISITOR (the agents list, a profile, a transaction's counterparty): the image, the name, the id, the owner, the status and
 *           the description, and nothing of the owner's contact data, wallet, gateways or countries.
 *
 * Before this class the card came only from the agencies feature, so a server with the payment gateways alone answered the owner with
 * five plain fields: no coins, no phone, no gateways, and `image` where the app reads `img`. The keys here are the ones the app reads.
 */
class ChargeAgencyCardResource extends JsonResource
{
    public function toArray($request)
    {
        // app_owner_id is a string column on some rows: the loose comparison is deliberate; a vacant seat is NULL and auth()->id() is never null here
        $isOwner = $this->app_owner_id == auth()->id();
        $owner = $isOwner && $request->user() ? $request->user() : $this->owner;

        return [
            'id' => $this->id ?? 0,
            'name' => $this->name ?? '',
            'img' => $this->img ?? '',
            'owner' => new MiniUserResource($owner),
            'status' => $this->status ?? '',
            'contents' => $this->contents ?? '',
            // the agent's own payment methods: the owner edits them, a user who buys from him reads them (owner 2026-11-16)
            // read through the relation: a list of cards loads it once for the page (with('paymentMethods')), a single card asks once
            'payment_methods' => ChargeAgencyPaymentMethodResource::collection(method_exists($this->resource, 'paymentMethods') ? $this->paymentMethods : collect()),
            $this->mergeWhen($isOwner, [
                'phone' => $this->phone ?? '',
                'notice' => $this->notice ?? '',
                'url' => $this->url ?? '',
                'coins' => $this->coins ?? 0,
                // no dollar earnings in a server without the agencies feature: the keys stay so the app parses the same shape
                'dollar' => 0,
                'salaryTransfer' => 0,
                'earning_transfer_balance_usd' => 0.0,
            ]),
        ];
    }
}
