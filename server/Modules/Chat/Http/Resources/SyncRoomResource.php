<?php

namespace Modules\Chat\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SyncRoomResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $membership = $this->my_membership ?? null;

        $myLastReadSeq = $membership ? (int) $membership->last_read_seq : 0;
        $lastSeq       = (int) $this->last_seq;
        $clearedSeq    = $membership ? (int) $membership->cleared_seq : 0;
        $lastMessage   = $this->relationLoaded('lastMessage') && $this->lastMessage && (int) $this->lastMessage->server_seq > $clearedSeq
            ? $this->lastMessage
            : null;

        $block = app(\Modules\Chat\Support\RoomKinds::class)->syncBlock($this->resource);

        $peer = null;
        $peerGone = false;
        if (!$block) {
            $callerId = (int) $request->user()->id;
            $peer = ((int) $this->user_id === $callerId) ? $this->userTwo : $this->userOne;
            $peerGone = $peer?->trashed() ?? false;
        }

        return [
            'room_id'          => (int) $this->id,
            'type'             => $block ? $block[0] : 'dm',
            'last_seq'         => $lastSeq,
            'my_last_read_seq' => $myLastReadSeq,
            'unread_count'     => max(0, $lastSeq - $myLastReadSeq),
            'my_role'          => $membership?->role,
            'peer_user_id'     => $peerGone ? null : $peer?->id,
            'title'            => $peer ? \Modules\Chat\Support\ChatPeerName::of($peer) : null,
            'avatar'           => $peerGone ? null : \App\Support\Avatar::of($peer),
            'muted_until'      => optional($membership?->muted_until)->toIso8601String(),
            'pinned_at'        => optional($membership?->pinned_at)->toIso8601String(),
            'cleared_seq'      => $clearedSeq,
            ...($block ? [$block[1] => $block[2]] : []),
            'last_message'     => $lastMessage ? new SyncMessageResource($lastMessage) : null,
            'last_message_at'  => optional($this->last_message_at)->toIso8601String(),
            'updated_at'       => optional($this->updated_at)->toIso8601String(),
        ];
    }
}
