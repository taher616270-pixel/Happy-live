<?php

namespace Modules\PaymentGateways\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/** A payment method of a charging agent as the app reads it: the id, the agent's own name, the picture's path and its place. */
class ChargeAgencyPaymentMethodResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => (int) $this->id,
            'name' => (string) $this->name,
            'image' => (string) $this->image,
            'sort' => (int) $this->sort,
        ];
    }
}
