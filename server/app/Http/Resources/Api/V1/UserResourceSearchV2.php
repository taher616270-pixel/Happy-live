<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Resources\Json\JsonResource;
class UserResourceSearchV2 extends JsonResource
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
            'id'=>@$this->id, // both
            'uid'=>@$this->uid, // both
            'name'=>@$this->name?:'', // both
            // what the features add to a found user (the profile feature: the profile card with the picture); none installed: none
            ...\App\Support\UserPayload::extras($this, 'search_user', $this->resource),
            'type_user'            => intval(@$this->type_user) ?: 0, // both
            ...\App\Support\UserIdFields::fields($this),
        ];
        return $data;
    }

}
