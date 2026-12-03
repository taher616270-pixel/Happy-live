<?php

namespace App\Http\Resources\Api\V1;

use App\Helpers\StorageHelper;
use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;

class ProfileResource extends JsonResource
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
            'image' => StorageHelper::url($this->avatar),
            ...\App\Support\UserPayload::extras($this->resource, 'profile_card', $this->resource),
        ];
    }
}
