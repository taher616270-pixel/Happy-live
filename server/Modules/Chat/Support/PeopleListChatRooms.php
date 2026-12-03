<?php

namespace Modules\Chat\Support;

use App\Models\User;

final class PeopleListChatRooms
{
    public static function relations(array $ctx): array
    {
        $userId = (int) ($ctx['user_id'] ?? 0);

        if ($userId === 0 || $userId !== (int) auth()->id()) {
            return [];
        }

        return [
            'chatRoomsAsUser' => self::unread('user_id2', $userId),
            'chatRoomsAsUser2' => self::unread('user_id', $userId),
        ];
    }

    public static function item(User $person): array
    {
        $room = null;
        if ($person->relationLoaded('chatRoomsAsUser') || $person->relationLoaded('chatRoomsAsUser2')) {
            $room = $person->chatRoomsAsUser->first() ?? $person->chatRoomsAsUser2->first();
        }

        return ['chat_id' => $room?->id, 'unread_messages_count' => (int) ($room?->unread_messages_count ?? 0)];
    }

    private static function unread(string $myColumn, int $userId): \Closure
    {
        return function ($q) use ($myColumn, $userId) {
            $q->where($myColumn, $userId)
                ->withCount(['messages as unread_messages_count' => function ($query) use ($userId) {
                    $query->where('user_id', '<>', $userId)
                        ->where('status', '<>', 'seen');
                }]);
        };
    }
}
