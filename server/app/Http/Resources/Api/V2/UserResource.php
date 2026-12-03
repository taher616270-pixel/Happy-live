<?php

namespace App\Http\Resources\Api\V2;
use App\Helpers\StorageHelper;

use App\Helpers\Common;
use App\Http\Resources\Api\V1\ProfileResource;
use App\helper\UserDataHelper;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param \Illuminate\Http\Request $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        $presence = UserDataHelper::presence($this->resource, respectPackExpiry: true);

        $data      = [
            'id'      => @$this->id,
            'uid'    => @$this->uid,
            ...\App\Support\UserIdFields::fields($this),
            'notification_id'      => \App\Support\PushToken::shownTo(request()->user()?->id, @$this->id, @$this->notification_id),
            'name'                 => \App\Support\Identity\UserName::orFallback(@$this->name, @$this->uid),
            'nick_name'            => @$this->nick_name,
            ...\App\Support\UserPayload::extras($this, 'user_v2', $this->resource),
            'bio'                  => @$this->bio ?: '',
            'online'               => $presence['online'],
            'last_seen_at'         => $presence['last_seen_at'],
            'online_time'          => UserDataHelper::formatOnlineTime($this->resource),

            'type_user'            => intval($this->type_user) ?: 0,
        ];

        if ($this->pivot) {
            $data['visit_time'] = $this->pivot->updated_at;
        }
        return $data;
    }

}
