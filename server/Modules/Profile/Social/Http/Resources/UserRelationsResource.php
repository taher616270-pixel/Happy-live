<?php

namespace Modules\Profile\Social\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Profile\Social\Http\Resources\Concerns\ListsPeopleWithLevels;

/** A person in the following / followers / friends / "follows me" / people-I-may-know lists. */
class UserRelationsResource extends JsonResource
{
    use ListsPeopleWithLevels;

    public function toArray($request)
    {
        return [
            'id' => @$this->id,
            'name' => @$this->name ?: '',
            'profile' => [
                'image' => \App\Support\Avatar::of($this),
            ],
            ...$this->look(),
            // the one contract of every payload: is_follow = I follow him, is_followed = he follows me
            'is_follow' => $this->followedByAuthUser !== null,
            'is_followed' => $this->followerByAuthUser !== null,
            ...\App\Support\UserIdFields::fields($this),
            'deleted_at' => $this->deleted_at,
            // what other features add to a person of these lists (the chat with him, ...)
            ...\App\Support\UserPayload::extras($this, 'relations_list_item', $this->resource),
        ];
    }
}
