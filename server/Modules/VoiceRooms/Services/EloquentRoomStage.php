<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Services;

use Modules\VoiceRooms\Support\Rooms\RoomStage;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Jobs\SendRoomDataJob;

/** The voice rooms' answer to the RoomStage port: the room reads a feature inside a room (the lucky box) used to run on the Room model itself. */
final class EloquentRoomStage implements RoomStage
{
    public function findRoom(?string $uid, int|string|null $id): ?object
    {
        // grouped: ungrouped, where()->orWhere() is evaluated against the whole query
        $room = Room::query()->select('id', 'uid')->where(function ($q) use ($uid, $id) {
            $q->when($uid, fn ($w) => $w->where('uid', $uid))
                ->when($id, fn ($w) => $w->orWhere('id', $id));
        })->first();

        return $room === null ? null : (object) ['id' => (int) $room->id, 'uid' => (int) $room->uid];
    }

    public function bannerCard(int $roomId): array
    {
        $room = Room::with('owner')->find($roomId);
        if ($room === null) {
            return [];
        }

        return [
            'id' => $room->id,
            'uid' => $room->owner?->uid,
            'room_name' => $room->room_name ?? '',
            'room_session' => $room->session,
            'room_owner_id' => $room->uid,
            'is_password' => $room->room_pass ? true : false,
            'room_cover' => $room->room_cover ?? '',
            'room_background' => $room->final_room_image ?? '',
            'room_mode' => $room->mode,
            'room_type' => $room->type,
        ];
    }

    public function roomCards(array $roomIds): array
    {
        $cards = [];
        foreach (Room::query()->select('id', 'room_name', 'room_cover')->whereIn('id', $roomIds)->get() as $room) {
            $cards[(int) $room->id] = ['name' => $room->room_name, 'cover' => $room->room_cover, 'url' => admin_url('rooms/' . $room->id)];
        }

        return $cards;
    }

    public function roomIdsOwnedIn(array $countryIds): \Illuminate\Contracts\Database\Query\Builder|array
    {
        return Room::query()->select('id')->whereHas('owner', fn ($q) => $q->whereIn('country_id', $countryIds));
    }

    public function modelClass(): ?string
    {
        return Room::class;
    }

    public function sendFrame(int $roomId, int $userId, string $frame): void
    {
        dispatchRoomFrame(new SendRoomDataJob($roomId, $userId, [$frame]));
    }
}
