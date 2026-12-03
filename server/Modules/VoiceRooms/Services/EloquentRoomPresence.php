<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Services;

use Modules\VoiceRooms\Domain\Services\MicService;
use Modules\VoiceRooms\Entities\EnteredRoom;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Entities\RoomMicrophone;
use Modules\VoiceRooms\Entities\RoomVisitor;
use App\Models\User;
use Modules\VoiceRooms\Repositories\RoomVisitorRepository;
use Modules\VoiceRooms\Services\RoomLifecycleService;
use Modules\VoiceRooms\Support\Rooms\RoomPresence;

/** The voice rooms' answer to "where is he" and the room-side half of taking him out (B3; moved out of BanEnforcer/BanUser as they were). */
final class EloquentRoomPresence implements RoomPresence
{
    public function roomIdsOf(int $userId, int $nowRoomUid = 0, bool $everyOwnRoom = false): array
    {
        $ids = RoomVisitor::query()->where('user_id', $userId)->pluck('room_id')
            ->merge(RoomMicrophone::query()->where('user_id', $userId)->pluck('room_id'))
            ->merge(Room::query()->where('uid', $userId)->when(! $everyOwnRoom, fn ($q) => $q->where('is_live', true))->pluck('id'));

        if ($nowRoomUid > 0) {
            $ids->push((int) EnteredRoom::query()->where('uid', $userId)
                ->where(fn ($q) => $q->where('rid', $nowRoomUid)->orWhere('ruid', $nowRoomUid))
                ->orderByDesc('entered_at')->value('rid'));
            $ids->push((int) Room::query()->whereKey($nowRoomUid)->value('id'));
        }

        return $this->existing($ids->filter()->unique()->values()->all());
    }

    public function seatRoomIds(int $userId): array
    {
        return $this->existing(RoomMicrophone::query()->where('user_id', $userId)->pluck('room_id')->all());
    }

    public function visitingRoomIds(int $userId, int $extraRoomId = 0): array
    {
        $ids = RoomVisitor::query()->where('user_id', $userId)->pluck('room_id')->push($extraRoomId)->filter();

        return $this->existing($ids->all());
    }

    public function currentRoomId(int $userId, int $nowRoomUid): int
    {
        if ($nowRoomUid <= 0) {
            return 0;
        }

        return (int) EnteredRoom::query()
            ->where('uid', $userId)
            ->where(fn ($q) => $q->where('rid', $nowRoomUid)->orWhere('ruid', $nowRoomUid))
            ->orderByDesc('entered_at')
            ->value('rid');
    }

    public function enteredRoomIdsSince(int $userId, \DateTimeInterface $since): array
    {
        return EnteredRoom::query()->where('uid', $userId)->where('entered_at', '>=', $since)
            ->pluck('rid')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    public function userIdsIn(int $roomId): array
    {
        return RoomVisitor::query()->where('room_id', $roomId)->pluck('user_id')
            ->merge(RoomMicrophone::query()->where('room_id', $roomId)->pluck('user_id'))
            ->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    public function visitorIdsOf(int $roomId, int $exceptUserId = 0): array
    {
        return RoomVisitor::query()->where('room_id', $roomId)->where('user_id', '!=', $exceptUserId)
            ->pluck('user_id')->map(fn ($id) => (int) $id)->all();
    }

    public function ownerIdOf(int $roomId): ?int
    {
        $uid = Room::query()->whereKey($roomId)->value('uid');

        return $uid === null ? null : (int) $uid;
    }

    public function freeSeat(int $userId, int $roomId): void
    {
        $user = User::query()->find($userId);
        $room = Room::query()->find($roomId);
        if ($user && $room) {
            app(MicService::class)->goMicrophoneHand2($user, $room);
        }
    }

    public function removeVisitor(int $userId, int $roomId): void
    {
        app(RoomVisitorRepository::class)->removeVisitor($roomId, $userId);
    }

    public function closeRoom(int $roomId): void
    {
        $room = Room::query()->find($roomId);
        if ($room) {
            RoomLifecycleService::kickOfAllUsersRoom($room);
        }
    }

    /**
     * @param  list<int|string>  $ids
     * @return list<int>
     */
    private function existing(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', array_filter($ids))));
        if ($ids === []) {
            return [];
        }

        return Room::query()->whereIn('id', $ids)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }
}
