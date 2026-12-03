<?php

namespace App\Http\Resources\Api\V1;
use App\Helpers\StorageHelper;

use Illuminate\Http\Resources\Json\JsonResource;

class OnlineResource extends JsonResource
{

    public function toArray($request)
    {
        return [
            'id' => $this->id ?? 0,
            'uid' => $this->uid ?? 0,
            'name' => $this->name ?? '',
            'image' => \App\Support\Avatar::of($this) ?? '',
            'deleted_at' => $this->deleted_at ?? '',
            // the keys the installed features add to this answer (the conversation with the signed-in user: chat_id, unread_messages_count)
            ...\App\Support\UserPayload::extras($this, 'online_user', $this->resource),
        ];
    }
}
