<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Services;

use Modules\VoiceRooms\Http\Resources\Api\V1\RoomSearchResource;
use Modules\VoiceRooms\Entities\Room;
use App\Models\User;
use Modules\VoiceRooms\Support\Rooms\RoomDirectory;
use Illuminate\Support\Facades\Auth;

/**
 * The voice rooms feature's answer to the base's RoomDirectory port (R2). The query bodies are the ones that lived in the base
 * (FollowTrait, SendShareGroupChatNotificationJob, SearchRepository) moved here unchanged; only the room half of the merged
 * search is shaped (RoomSearchResource) before it crosses back.
 */
final class EloquentRoomDirectory implements RoomDirectory
{
    /** @return list<int> */
    public function openRoomOwnerIds(): array
    {
        return Room::query()->where('room_status', 1)->where('is_afk', 1)->pluck('uid')->all();
    }

    /** @return array{image: ?string}|null */
    public function shareCard(int $roomId): ?array
    {
        $room = Room::select('id', 'room_cover', 'mode', 'is_pk_custom')->find($roomId);
        if ($room === null) {
            return null;
        }

        return ['image' => $room->room_cover ?? $room->final_room_image];
    }

    /** The status of the room's latest PK while it has not ended, else 0. */
    public function activePkStatus(int $roomId): int
    {
        return app(\Modules\VoiceRooms\Contracts\RoomPks::class)->runningStatus($roomId);
    }

    /** @return list<array<string, mixed>> */
    public function searchRooms(int $userId, string $keywords): array
    {
        // a room hides itself from a person with its own room ban (room_black), not with a personal block between two users
        $blockedUserIds = [];

        $user = User::query()
            ->fitterByUid($keywords)
            ->addSelect('*')
            ->selectRaw("((LENGTH(uid) - LENGTH(REPLACE(uid, ?, ''))) / CHAR_LENGTH(uid)) * 100 AS matching_percentage", [$keywords])
            ->orderByDesc('matching_percentage')
            ->first();

        if (! $user || \Modules\VoiceRooms\Support\VipRoomPrivileges::hiddenRoom($user->id)) {
            return [];
        }

        $keywords = $user->id;

        $query = Room::with([
            'owner',
            ...\App\Support\UserPayload::value(null, 'bag_eager', 'owner', [], ['shape' => 'packs_ware']),
        ])
            ->whereHas('owner', function ($query) {
                $query->where('status', 1);
            })
            ->where(function ($query) use ($keywords, $blockedUserIds) {
                // exact owner match: LIKE '12%' also surfaced rooms of owners 120-129
                $query->where('uid', $keywords)
                    ->whereNotIn('uid', $blockedUserIds);
            })
            ->where('type', 'audio')
            ->orderBy('hot', 'desc')
            ->take(2);

        return $this->shaped($query->get());
    }

    /**
     * @param  list<int|string>  $blockedUserIds
     * @return list<array<string, mixed>>
     */
    public function searchRoomsV2(int $userId, string $keywords, array $blockedUserIds): array
    {
        $user = User::query()
            ->fitterByUid($keywords)
            ->addSelect('*')
            ->selectRaw("((LENGTH(uid) - LENGTH(REPLACE(uid, ?, ''))) / CHAR_LENGTH(uid)) * 100 AS matching_percentage", [$keywords])
            ->orderByDesc('matching_percentage')
            ->first();

        if (! $user || \Modules\VoiceRooms\Support\VipRoomPrivileges::hiddenRoom($user->id)) {
            return [];
        }

        $keywords = $user->id;

        return $this->shaped(Room::with([
            'owner',
            ...\App\Support\UserPayload::value(null, 'bag_eager', 'owner', [], ['shape' => 'packs_ware']),
        ])
            ->whereHas('owner', function ($query) {
                $query->where('status', 1);
            })
            ->where(function ($query) use ($keywords, $blockedUserIds) {
                // exact owner match: LIKE '12%' also surfaced rooms of owners 120-129
                $query->where('uid', $keywords)
                    ->whereNotIn('uid', $blockedUserIds);
            })
            ->where('type', 'audio')
            ->orderBy('hot', 'desc')
            ->take(2)
            ->get());
    }

    /** @return list<array<string, mixed>> */
    private function shaped(\Illuminate\Database\Eloquent\Collection $rooms): array
    {
        return array_values(RoomSearchResource::collection($rooms)->resolve());
    }

    public function ownersRooms(\Illuminate\Http\Request $request, array $ownerIds): mixed
    {
        return \Modules\VoiceRooms\Http\Resources\Api\V1\RoomResource::collection(app(\Modules\VoiceRooms\Domain\Repositories\RoomRepository::class)->all($request, $ownerIds));
    }
}
