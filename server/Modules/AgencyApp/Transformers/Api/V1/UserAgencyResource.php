<?php

namespace Modules\AgencyApp\Transformers\Api\V1;

use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Resources\Api\V1\MiniUserResource;

class UserAgencyResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */




    public function toArray($request)
    {
        $owner = $this->app_owner_id == $this->id ? new \stdClass() : new MiniUserResource($this->owner);
        return [
            'id'     => $this->id,
            'name'   => $this->name,
            'status' => $this->status,
            'image' => $this->img,
            'member_count' => count($this?->members),
            'owner'  => $owner,
        ];
    }
}
