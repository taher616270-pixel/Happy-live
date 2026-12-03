<?php

namespace Modules\PaymentGateways\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class GeneralAgencyResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {

        $data = [
            'id'   => @$this->id,
            'name' => @$this->name ?: '',
            'image' => @$this->img ?? '',
            'owner' => new ChargeAgentResource($this)


        ];
        return $data;
    }
}
