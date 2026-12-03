<?php

namespace App\Http\Resources\Api\V1;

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
        $presence = UserDataHelper::presence($this->resource);
        $data = [
            'id'                   => $this->id,
            'uid'                 => $this->uid,
            ...\App\Support\UserIdFields::fields($this),
            'notification_id'      => \App\Support\PushToken::shownTo(request()->user()?->id, $this->id, $this->notification_id),
            'name'                 => \App\Support\Identity\UserName::orFallback($this->name, $this->uid),
            'deleted_at'           => $this->deleted_at,
            'nick_name'            => $this->nick_name,
            // the numbers and flags the installed features add to this card (nothing is added where none is installed)
            ...\App\Support\UserPayload::extras($this, 'user_v1', $this->resource),
            ...\App\Support\UserPayload::sharesAnswer('total_views', (int) $this->id),
            'bio'                  => $this->bio ?: '',
            'online'               => $presence['online'],
            'last_seen_at'         => $presence['last_seen_at'],
            'online_time'          => UserDataHelper::formatOnlineTime($this->resource),
            'type_user'            => intval($this->type_user) ?: 0,

            'avatar' => [
                'original' => \App\Support\Avatar::of($this) ?? '',
                // the sizes of the picture exist only where the picture does (the profile feature answers the 'avatar' part)
                'thumbnail' => \App\Support\UserPayload::has('avatar') ? ($this->profile?->avatar_thumb ?? \App\Services\Media\MediaFileService::getImageUrl($this->avatar, 'thumb')) : '',
                'medium' => \App\Support\UserPayload::has('avatar') ? ($this->profile?->avatar_medium ?? \App\Services\Media\MediaFileService::getImageUrl($this->avatar, 'medium')) : '',
                'large' => \App\Support\UserPayload::has('avatar') ? ($this->profile?->avatar_large ?? \App\Services\Media\MediaFileService::getImageUrl($this->avatar, 'large')) : '',
            ],

        ];
        if ($this->pivot) {
            $data['visit_time'] = $this->pivot->updated_at;
        }

        return $data;
    }
}
