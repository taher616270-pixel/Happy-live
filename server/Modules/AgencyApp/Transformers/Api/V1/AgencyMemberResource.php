<?php

namespace Modules\AgencyApp\Transformers\Api\V1;

use Illuminate\Http\Resources\Json\JsonResource;

class AgencyMemberResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        return [
            
        
                'id' => $this->id ?? 0,
                'uid' => $this->uid ?? '',
                'name' => @$this->name ?? '',
                'image' => \App\Support\Avatar::of($this) ?? '',
       
        ];
    }
}
