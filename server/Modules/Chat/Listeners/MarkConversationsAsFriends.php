<?php

namespace Modules\Chat\Listeners;

use Modules\Chat\Entities\ChatRoom;

class MarkConversationsAsFriends
{
    public function handle(int $userId, int $receiverId): void
    {
        ChatRoom::where(function ($q) use ($userId, $receiverId) {
            $q->where('user_id', $userId)->where('user_id2', $receiverId);
        })
            ->orWhere(function ($q) use ($userId, $receiverId) {
                $q->where('user_id', $receiverId)->where('user_id2', $userId);
            })
            ->update(['type' => 'friends']);
    }

    public function unfriend(int $userId, int $otherId): void
    {
        ChatRoom::where('type', 'friends')->where(function ($q) use ($userId, $otherId) {
            $q->where(function ($p) use ($userId, $otherId) {
                $p->where('user_id', $userId)->where('user_id2', $otherId);
            })->orWhere(function ($p) use ($userId, $otherId) {
                $p->where('user_id', $otherId)->where('user_id2', $userId);
            });
        })->update(['type' => 'guest']);
    }
}
