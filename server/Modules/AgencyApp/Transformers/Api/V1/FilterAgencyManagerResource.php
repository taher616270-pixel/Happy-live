<?php

namespace Modules\AgencyApp\Transformers\Api\V1;

use Illuminate\Http\Resources\Json\JsonResource;

class FilterAgencyManagerResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {

        $type = '';
        // if (($this->ownAgency?->Shipping_agency == 1) && ($this->ownAgency?->Host_agency == 1)) {
        //     $type = 'hosts and shipping';
        // } elseif (($this->ownAgency?->Shipping_agency == 0) && ($this->ownAgency?->Host_agency == 1)) {
        //     $type = 'hosts';
        // } elseif (($this->ownAgency?->Shipping_agency == 1) && ($this->ownAgency?->Host_agency == 0)) {
        //     $type = 'shipping';
        // }
        if ($this->ownAgency?->type == 1 ) {
            $type = 'hosts ';
         
        } elseif ($this->ownAgency?->type == 2) {
            $type = 'shipping';
        }
        return [
            'id' => $this->id,
            'agency_id' => (string)$this->agency_id ?? '0',
            'uid' => $this->uid,
            'name' => @$this->name,
            'image' => \App\Support\Avatar::of($this),
            'total_member' => $this->ownAgency?->members->count(),
            'agency' => [
                'members' => AgencyMemberResource::collection($this->ownAgency?->members),
                'id' => $this->ownAgency?->id ?? 0,
                'name' => @$this->ownAgency?->name ?? '',
                'image' => @$this->ownAgency?->img ?? '',
                'agency_type' => $type,
            ],
        ];
    }
}
