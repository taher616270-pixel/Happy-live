<?php

namespace Modules\Profile\Http\Resources;
use App\Helpers\StorageHelper;

use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;

class ProfileResourceSerche extends JsonResource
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
            'image'=>$this->avatar?:'',
            ...\App\Support\UserPayload::extras($this->resource, 'profile_search_card', $this->resource),
        ];
    }
}
