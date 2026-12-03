<?php

namespace Modules\VoiceRooms\Support;

use App\Support\FeatureCalls;
use App\Support\UserPayload;
use Illuminate\Support\Facades\Cache;
use Modules\VoiceRooms\Entities\Room;

/**
 * The four VIP privileges that belong to the rooms: 9 protected from a kick, 15 protected from a ban, 16 the hidden room, 17 the
 * anonymous entry. The rooms register them in the panel slot `vip.privileges` (VoiceRoomsServiceProvider) and ask `vip.privilege_has`
 * before acting; a server without the VIP feature answers false to every question here and nobody is protected, hidden or anonymous.
 */
final class VipRoomPrivileges
{
    public const KICK_PROTECTION = 9;

    public const BAN_PROTECTION = 15;

    public const HIDDEN_ROOM = 16;

    public const ANONYMOUS_ENTRY = 17;

    public const KINDS = [self::KICK_PROTECTION, self::BAN_PROTECTION, self::HIDDEN_ROOM, self::ANONYMOUS_ENTRY];

    public static function holds(int|string|null $userId, int $kind): bool
    {
        return (int) $userId > 0 && (bool) FeatureCalls::call('vip.privilege_has', false, (int) $userId, $kind);
    }

    public static function kickProtected(int|string|null $userId): bool
    {
        return self::holds($userId, self::KICK_PROTECTION);
    }

    /** a ban is refused for ban protection, and kick protection covers it too (the union of the two guards the rooms always had) */
    public static function banProtected(int|string|null $userId): bool
    {
        return self::holds($userId, self::BAN_PROTECTION) || self::holds($userId, self::KICK_PROTECTION);
    }

    public static function hiddenRoom(int|string|null $userId): bool
    {
        return self::holds($userId, self::HIDDEN_ROOM);
    }

    public static function anonymous(int|string|null $userId): bool
    {
        return self::holds($userId, self::ANONYMOUS_ENTRY);
    }

    /**
     * Of these users, the ones who hold the privilege. The VIP answers for the whole list in a few queries (the preload), not one
     * round per user.
     *
     * @param  iterable<int|string>  $userIds
     * @return list<int>
     */
    public static function holders(iterable $userIds, int $kind): array
    {
        $ids = [];
        foreach ($userIds as $id) {
            if ((int) $id > 0) {
                $ids[(int) $id] = (int) $id;
            }
        }
        if ($ids === []) {
            return [];
        }
        // one read for EVERY id of the list (the VIP preloads them all at once): the answers below then cost nothing per person
        UserPayload::value(null, 'privileges_preload', array_values($ids), null);

        return array_values(array_filter($ids, fn (int $id): bool => self::holds($id, $kind)));
    }

    /**
     * The owners of the open rooms who hide their room: kept off every list and search. Asked of the owners of the rooms that are open, and
     * remembered for a short while because the lists are the busiest endpoint.
     *
     * @return list<int>
     */
    public static function hiddenRoomOwnerIds(): array
    {
        return Cache::remember('rooms:blocked_user_ids', 45, function (): array {
            $owners = Room::query()->where('room_status', 1)->pluck('uid')->unique()->values()->all();
            $hidden = [];
            foreach (array_chunk($owners, 1000) as $chunk) {
                $hidden = [...$hidden, ...self::holders($chunk, self::HIDDEN_ROOM)];
            }

            return $hidden;
        });
    }
}
