<?php

namespace Modules\Profile\Social\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/** A friend request in the page's two lists: the person on the other side (the sender in "received", the receiver in "sent"). */
class FriendRequestResource extends JsonResource
{
    public function toArray($request)
    {
        $sent = $request->query('type') === 'sent';
        $person = $sent ? $this->receiver : $this->sender;

        return [
            'id' => (int) $this->id,
            'type' => $sent ? 'sent' : 'received',
            'seen' => $this->seen_at !== null,
            'created_at' => $this->created_at,
            'user' => $person ? [
                'id' => (int) $person->id,
                'name' => (string) $person->name,
                'profile' => ['image' => \App\Support\Avatar::of($person)],
                ...\App\Support\UserIdFields::fields($person),
            ] : null,
        ];
    }
}
