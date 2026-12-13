<?php

namespace Modules\AgencyApp\Transformers\Api\V1;

use App\Models\User;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\AgencyApp\Transformers\Api\V1\AdminsAgencyResource;

class FilterAgencyResource extends JsonResource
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
        // if (($this->Shipping_agency == 1) && ($this->Host_agency == 1)) {
        //     $type = 'hosts and shipping';
        // } elseif (($this->Shipping_agency == 0) && ($this->Host_agency == 1)) {
        //     $type = 'hosts';
        // } elseif (($this->Shipping_agency == 1) && ($this->Host_agency == 0)) {
        //     $type = 'shipping';
        // }
        if ($this->type == 1) {
            $type = 'hosts ';
        } elseif ($this->type == 2) {
            $type = 'shipping';
        }

        // the frame the owner wears: the bag answers (an agency card without the bag has no frame)
        $noFrame = ['frame' => '', 'frame_type' => ''];
        $ownerFrame = $this->owner instanceof User ? \App\Support\UserPayload::value($this, 'frame_card', $this->owner, $noFrame) : $noFrame;

        return [
            'id' => $this->id,
            'name' => @$this->name,
            'image' => @$this->img,
            'total_members' => $this->members->count(),
            'members' => AgencyMemberResource::collection($this->members),
            'agency_type' =>  $type,
            'is_join_request' => \Modules\AgencyApp\Support\AgencyRosterFields::joinRequested($this->resource, request()->user()->id),
            'owner' => [
                'id' => $this->owner->id ?? 0,
                'uid' => $this->owner->uid ?? '',
                'name' => @$this->owner->name ?? '',
                'image' => \App\Support\Avatar::of($this->owner) ?? '',
                'frame' => $ownerFrame['frame'],
                'frame_type' => $ownerFrame['frame_type'],
            ],
            'admins' => AdminsAgencyResource::collection($this->admins),
            'star' => \Modules\AgencyApp\Support\AgencyRosterFields::star($this->resource),
            'country' => \Modules\AgencyApp\Support\AgencyRosterFields::country($this->resource),
            'bio'               => $this->contents,
        ];
    }
}
