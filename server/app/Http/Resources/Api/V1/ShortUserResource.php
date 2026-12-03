<?php

namespace App\Http\Resources\Api\V1;
use App\Helpers\StorageHelper;

use Illuminate\Http\Resources\Json\JsonResource;

class ShortUserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        if (!@$this->id) {
            return;
        }
        $data = [
            'id' => @$this->id,
            'uid' => @$this->uid,
            'name' => @$this->name ?: '',
            ...\App\Support\UserPayload::extras($this, 'short_user', $this->resource),
        ];

        return $data;
    }

}
