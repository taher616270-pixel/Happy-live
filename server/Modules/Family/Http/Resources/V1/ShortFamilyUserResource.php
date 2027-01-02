<?php

namespace Modules\Family\Http\Resources\V1;

use Modules\Family\Entities\Family;
use Illuminate\Http\Resources\Json\JsonResource;

class ShortFamilyUserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
       if(!@$this->id){
           return ;
       }

        $data = [
            'id'=>@$this->user?->id,
           'is_family_admin'=> @$this->user?->is_family_admin,
            'name'  => $this->user?->name,
            'profile'=> [
                'image' => \App\Support\Avatar::of($this->user),
            ],
            'family_status' => @$this->user_type,
            'type_user'            => intval(@$this->user?->type_user) ?: 0, // both
        ];
        return $data;
    }

}
