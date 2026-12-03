<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Resources\Json\JsonResource;
class UserResourceSerche extends JsonResource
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
            ...\App\Support\UserPayload::extras($this, 'user_search_v1', $this->resource),
            'type_user'            => intval(@$this->type_user) ?: 0, // both
            ...\App\Support\UserIdFields::fields($this),
            'deleted_at' => $this->deleted_at,
        ];
        return $data;
    }



}
