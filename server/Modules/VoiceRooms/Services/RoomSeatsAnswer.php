<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Services;

use App\Models\User;
use App\Support\Avatar;
use App\Support\UserPayload;
use Modules\VoiceRooms\Contracts\RoomSeats as SeatSource;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Entities\RoomAdministrator;
use Modules\VoiceRooms\Entities\RoomMicrophone;
use Modules\VoiceRooms\Entities\RoomVisitor;
use Modules\VoiceRooms\Ports\RoomSeats;

/**
 * The rooms' answer to {@see RoomSeats}. $roomId is the room's id (`rooms.id`), the name the engine and the app's room use. The seats come from where
 * the rooms read them (the real-time kit, the rooms' own column when it cannot answer), the people on them from one read of the users, whatever the
 * number of seats. Writes nothing.
 */
final class RoomSeatsAnswer implements RoomSeats
{
    public function __construct(private readonly SeatSource $seats)
    {
    }

    public function seated(string $roomId): array
    {
        if (! ctype_digit($roomId)) {
            return [];
        }
        // closed: what the room's entrance refuses (`room_status` 2, a closed or banned room)
        $room = Room::query()->select(['id', 'microphone', 'room_status'])->whereKey((int) $roomId)->first();
        if ($room === null || (int) $room->room_status === 2) {
            return [];
        }
        $occupants = $this->seats->occupants($room);
        if ($occupants === []) {
            return [];
        }
        ksort($occupants);
        $users = UserPayload::preload(User::query()->withoutProfileAppends()->whereIn('id', array_values(array_unique($occupants))), 'avatar')
            ->get()->keyBy('id');

        $out = [];
        foreach ($occupants as $location => $uid) {
            $user = $users->get($uid);
            if ($user === null) {
                continue;
            }
            $out[] = [
                'uid' => (int) $uid,
                'nickname' => (string) ($user->name ?? ''),
                'avatar' => $this->absolute(getImagePath(Avatar::of($user))),
                'location' => (int) $location,
            ];
        }

        return $out;
    }

    /** A stored picture as a full URL (the media disk's own URL, else this server's), or '' when there is none. */
    private function absolute(?string $path): string
    {
        if ($path === null || $path === '') {
            return '';
        }

        return preg_match('#^https?://#i', $path) === 1 ? $path : url($path);
    }

    public function isInRoom(string $roomId, int $userId): bool
    {
        if (! ctype_digit($roomId) || $userId <= 0) {
            return false;
        }

        return RoomVisitor::query()->where('room_id', (int) $roomId)->where('user_id', $userId)->exists()
            || RoomMicrophone::query()->where('room_id', (int) $roomId)->where('user_id', $userId)->exists();
    }

    /** The owner, an admin of `room_administrators`, or an admin of the older `rooms.room_admin` list: who `RoomHelper::can()` lets in. */
    public function isManager(string $roomId, int $userId): bool
    {
        if (! ctype_digit($roomId) || $userId <= 0) {
            return false;
        }
        $room = Room::query()->select(['id', 'uid', 'room_admin'])->whereKey((int) $roomId)->first();
        if ($room === null) {
            return false;
        }

        return (int) $room->uid === $userId
            || RoomAdministrator::query()->where('room_id', $room->id)->where('user_id', $userId)->exists()
            || in_array((string) $userId, explode(',', (string) ($room->room_admin ?? '')), true);
    }
}
