<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Services;

use App\Support\AfterCommit;
use App\Support\SchemaProbe;
use Modules\VoiceRooms\Gifts\Support\GiftRoom;
use Modules\VoiceRooms\Gifts\Support\GiftRooms;
use Modules\VoiceRooms\Services\UpgradeRoomLevelServices;
use Modules\VoiceRooms\Domain\Repositories\RoomRepository;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Jobs\SendRoomDataJob;
use Modules\VoiceRooms\Jobs\UpdateRoomCoinsJob;
use Modules\VoiceRooms\Jobs\UpdateRoomLevelJob;
use Modules\VoiceRooms\Repositories\Room\RoomTopUsersRepository;

/**
 * The voice rooms feature's answer to the gifts feature's GiftRooms port. The lookups, the writes and the jobs are the ones the
 * gift send ran itself before it stopped naming a Room: same columns, same order, same queues, same guards.
 */
final class EloquentGiftRooms implements GiftRooms
{
    /** the columns a send by the room's OWNER has always read */
    private const OWNER_COLUMNS = 'id,uid,room_name,room_cover,play_num,hot,room_pass,session,microphone,charizma_status,type,total_diamond,level,level_id';

    /** the columns a send by the room's ID has always read */
    private const ID_COLUMNS = 'id,uid,room_visitor,play_num,room_cover,room_name,hot,room_pass,session,microphone,charizma_status,type,total_diamond,level,level_id';

    /** the columns a lucky send has always read */
    private const LUCKY_COLUMNS = 'id,uid,play_num,room_pass,session,total_diamond,level,type,level_id,microphone,charizma_status';

    /** the columns the lucky job's history write has always read */
    private const HISTORY_COLUMNS = 'id,uid,play_num,hot,room_pass,session,microphone,type';

    /**
     * The column list of a read, without `charizma_status` on a server that has no charisma add-on (the add-on adds it to `rooms`): a gift to a
     * room there must not die on an unknown column; the room's charisma is then simply off.
     */
    public static function columns(string $list, ?bool $charisma = null): string
    {
        if ($charisma ?? SchemaProbe::hasColumn('rooms', 'charizma_status')) {
            return $list;
        }

        return implode(',', array_filter(explode(',', $list), fn (string $c) => $c !== 'charizma_status'));
    }

    public function __construct(private readonly RoomRepository $rooms)
    {
    }

    public function find(?int $ownerUid, ?int $roomId, string $kind = self::KIND_ROOM): ?GiftRoom
    {
        $room = $ownerUid !== null
            ? $this->rooms->findTypeUserRoom($ownerUid, selectRow: self::columns(self::OWNER_COLUMNS))
            : $this->rooms->findUserRoomById($roomId, self::columns(self::ID_COLUMNS));

        return $room === null ? null : $this->view($room);
    }

    public function findWithMics(?int $ownerUid, ?int $roomId, string $kind = self::KIND_ROOM): ?GiftRoom
    {
        $query = Room::withoutProfileAppends();
        $room = ($ownerUid !== null ? $query->where('uid', $ownerUid) : $query->where('id', $roomId))
            ->selectRaw(self::columns(self::LUCKY_COLUMNS))
            ->first();

        if ($room === null) {
            return null;
        }

        // who sits where comes from the seat port (the kit), by seat order: the first seat a user holds is the one the send has always reported
        $occupants = app(\Modules\VoiceRooms\Contracts\RoomSeats::class)->occupants($room);
        ksort($occupants);
        $positions = [];
        foreach ($occupants as $position => $userId) {
            $positions[(int) $userId] ??= (int) $position;
        }

        return $this->view($room, $positions);
    }

    public function findForHistory(int $roomId, string $kind = self::KIND_ROOM): ?GiftRoom
    {
        $room = Room::withoutProfileAppends()->where(['id' => $roomId])
            ->selectRaw(self::HISTORY_COLUMNS)
            ->with([
                'owner' => function ($query) {
                    $query->withoutProfileAppends();
                },
                'lastPk',
                ...\App\Support\KnownRelations::of(Room::class, ['lastPkSession']),
            ])->first();

        return $room === null ? null : $this->view($room);
    }

    public function addSession(GiftRoom $room, int|float $amount): void
    {
        $model = $room->model;
        // one atomic UPDATE ... SET session = session + ?, never a read-modify-write of this loaded copy (two gifts at once lost one)
        $model->incrementQuietly('session', $amount);

        $room->session = self::number($model->session);
    }

    public function incrementSession(int $roomId, int|float $amount, string $kind = self::KIND_ROOM): void
    {
        Room::where('id', $roomId)->increment('session', $amount);
    }

    public function refreshLifetime(GiftRoom $room): void
    {
        $room->lifetimeDiamonds = \Modules\VoiceRooms\Gifts\Support\RoomRank::value($room->id);
    }

    public function giftSettled(GiftRoom $room, int $senderId, int|float $total): void
    {
        if ($room->mode != '1' && $room->mode != '2') {
            AfterCommit::guarded(function () use ($senderId, $room, $total) {
                UpdateRoomCoinsJob::dispatch($senderId, $room->id, $total)
                    ->onQueue(getLeastBusyQueue('heavyProcessing') ?? 'default');
            }, 'UpdateRoomCoinsJob dispatch failed after a committed gift', ['room_id' => $room->id]);
        }

        if ($room->type == 'audio') {
            AfterCommit::guarded(function () use ($room, $total) {
                UpdateRoomLevelJob::dispatch($room->id, $total)
                    ->onQueue(getLeastBusyQueue('heavyProcessing') ?? 'default');
            }, 'UpdateRoomLevelJob dispatch failed after a committed gift', ['room_id' => $room->id]);
        }
    }

    public function creditTopUser(int $roomId, int $userId, int|float $coins, string $kind = self::KIND_ROOM): void
    {
        $topUser = (new RoomTopUsersRepository())->findOrCreate($roomId, $userId);
        // atomic: SET coins = coins + ?, so two gifts at once both count
        $topUser->increment('coins', $coins);
    }

    public function levelUp(int $roomId, int|float $total, string $kind = self::KIND_ROOM): void
    {
        $room = Room::find($roomId);
        if ($room) {
            (new UpgradeRoomLevelServices())->sendGift($room, $total);
        }
    }

    public function names(iterable $roomIds, string $kind = self::KIND_ROOM): array
    {
        $ids = is_array($roomIds) ? $roomIds : iterator_to_array($roomIds, false);

        return Room::query()->whereIn('id', $ids)->pluck('room_name', 'id')->all();
    }

    public function resolveId(int $number, string $kind = self::KIND_ROOM): ?int
    {
        if (Room::query()->where('id', $number)->exists()) {
            return $number;
        }

        $byUid = Room::query()->where('uid', $number)->value('id');

        return $byUid === null ? null : (int) $byUid;
    }

    public function publish(int $roomId, int $senderId, array $frames, string $kind = self::KIND_ROOM): void
    {
        dispatchRoomFrame(new SendRoomDataJob($roomId, $senderId, $frames));
    }

    private static function number(mixed $value): int|float
    {
        return is_numeric($value) ? $value + 0 : 0;
    }

    /**
     * @param  array<int, int>  $positions
     */
    private function view(Room $room, array $positions = []): GiftRoom
    {
        return new GiftRoom(
            id: (int) $room->id,
            uid: (int) $room->uid,
            type: (string) $room->type,
            mode: $room->mode,
            name: (string) ($room->room_name ?? ''),
            cover: (string) ($room->room_cover ?? ''),
            hasPassword: (bool) $room->room_pass,
            passwordSet: $room->room_pass != null && $room->room_pass != '',
            charismaOn: SchemaProbe::hasColumn('rooms', 'charizma_status') && (bool) $room->charizma_status,
            session: self::number($room->session),
            lifetimeDiamonds: \Modules\VoiceRooms\Gifts\Support\RoomRank::value((int) $room->id),
            micPositions: $positions,
            model: $room,
            lastPk: static fn (): bool => $room->lastPk !== null,
            sessionPk: static fn (): bool => $room->lastPkSession !== null,
            background: static fn (): string => (string) ($room->final_room_image ?? ''),
            owner: static fn (): string|int => $room->owner?->uid ?: 0,
        );
    }
}
