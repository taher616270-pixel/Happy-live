<?php

namespace App\Http\Resources\Api\V1;
use App\Helpers\StorageHelper;

use Carbon\Carbon;
use http\Client\Curl\User;
use Illuminate\Http\Resources\Json\JsonResource;

class MiniUserResource extends JsonResource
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
            ...\App\Support\UserPayload::extras($this, 'mini_user', $this->resource),
        ];

        return $data;
    }

}
