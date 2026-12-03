<?php

namespace App\Http\Resources\Api\V1;

use App\Helpers\StorageHelper;

use App\Models\User;
use App\Helpers\Common;
use Illuminate\Http\Resources\Json\JsonResource;

class ShowUserResource extends JsonResource
{

    /**
     * Transform the resource into an array.
     *
     * @param \Illuminate\Http\Request $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'uid' => $this->uid,
            ...\App\Support\UserIdFields::fields($this),
            'name' => $this->name ?? '',
            'gender' => \App\Support\UserPayload::value(null, 'gender', $this->resource, null),
            'avatar' => \App\Support\Avatar::of($this) ?? '',
            // the keys the installed features add to this answer (none installed: none in the answer)
            ...\App\Support\UserPayload::extras($this, 'show_user', $this->resource),
            'email' => @$this->email ?? '',
            'status' => @$this->status,
            'type_user' => $this->type_user,
        ];
    }
}
