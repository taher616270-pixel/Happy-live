<?php

declare(strict_types=1);

namespace Modules\Live\Services;

use Modules\VoiceRooms\Gifts\Support\GiftRoom;
use Modules\VoiceRooms\Gifts\Support\GiftRooms;
use Illuminate\Support\Facades\DB;
use Modules\Live\Jobs\SendStreamDataJob;
use Modules\Live\Models\LiveStream;

/**
 * The live broadcast as a place a gift can be sent to (the GiftRooms port, kind 'live'): the live feature asks its own table
 * (`f_live__streams`), never `rooms`. It wraps the binding it finds - the voice rooms', or the base's Null one - so every gift to a room is
 * answered exactly as before, and the gifts feature and the room add-ons (the room target, the boom, the PK) never learn that a stream exists.
 *
 * The sender says which kind of target a number names ({@see 'live'} for a stream, the default for a room): the number alone never
 * decides, so a room and a stream that share an id are never mixed up, and a user who hosts both is asked about the one the sender named. A call
 * of kind 'room' never reaches the streams; a call of kind 'live' never reaches the rooms.
 *
 * A stream's totals grow with one atomic UPDATE ... SET x = x + ? (two gifts at once both count) and only while the stream is on air:
 * `session` is the broadcast's own total (it starts over when the broadcast ends) and `diamonds` the lifetime one. A stream has no top-users
 * board and no room level, so those two calls do nothing for it.
 */
final class LiveGiftRooms implements GiftRooms
{
    public const TYPE = 'live';

    public function __construct(private readonly GiftRooms $rooms)
    {
    }

    public function find(?int $ownerUid, ?int $roomId, string $kind = self::KIND_ROOM): ?GiftRoom
    {
        return $kind === self::KIND_LIVE ? $this->stream($ownerUid, $roomId) : $this->rooms->find($ownerUid, $roomId, $kind);
    }

    public function findWithMics(?int $ownerUid, ?int $roomId, string $kind = self::KIND_ROOM): ?GiftRoom
    {
        return $kind === self::KIND_LIVE ? $this->stream($ownerUid, $roomId) : $this->rooms->findWithMics($ownerUid, $roomId, $kind);
    }

    public function findForHistory(int $roomId, string $kind = self::KIND_ROOM): ?GiftRoom
    {
        return $kind === self::KIND_LIVE ? $this->streamById($roomId) : $this->rooms->findForHistory($roomId, $kind);
    }

    public function addSession(GiftRoom $room, int|float $amount): void
    {
        if ($room->kind !== self::KIND_LIVE) {
            $this->rooms->addSession($room, $amount);

            return;
        }

        $this->grow($room->id, $amount);
        $fresh = LiveStream::query()->whereKey($room->id)->first(['session', 'diamonds']);
        $room->session = (int) ($fresh?->session ?? 0);
        $room->lifetimeDiamonds = (int) ($fresh?->diamonds ?? 0);
    }

    public function incrementSession(int $roomId, int|float $amount, string $kind = self::KIND_ROOM): void
    {
        if ($kind === self::KIND_LIVE) {
            $this->grow($roomId, $amount);

            return;
        }

        $this->rooms->incrementSession($roomId, $amount, $kind);
    }

    public function refreshLifetime(GiftRoom $room): void
    {
        if ($room->kind !== self::KIND_LIVE) {
            $this->rooms->refreshLifetime($room);

            return;
        }

        $room->lifetimeDiamonds = (int) LiveStream::query()->whereKey($room->id)->value('diamonds');
    }

    public function giftSettled(GiftRoom $room, int $senderId, int|float $total): void
    {
        if ($room->kind !== self::KIND_LIVE) {
            $this->rooms->giftSettled($room, $senderId, $total);
        }
    }

    public function creditTopUser(int $roomId, int $userId, int|float $coins, string $kind = self::KIND_ROOM): void
    {
        if ($kind !== self::KIND_LIVE) {
            $this->rooms->creditTopUser($roomId, $userId, $coins, $kind);
        }
    }

    public function levelUp(int $roomId, int|float $total, string $kind = self::KIND_ROOM): void
    {
        if ($kind !== self::KIND_LIVE) {
            $this->rooms->levelUp($roomId, $total, $kind);
        }
    }

    public function names(iterable $roomIds, string $kind = self::KIND_ROOM): array
    {
        if ($kind !== self::KIND_LIVE) {
            return $this->rooms->names($roomIds, $kind);
        }
        $ids = is_array($roomIds) ? $roomIds : iterator_to_array($roomIds, false);

        return LiveStream::query()->whereIn('id', $ids)->pluck('title', 'id')->all();
    }

    public function resolveId(int $number, string $kind = self::KIND_ROOM): ?int
    {
        if ($kind !== self::KIND_LIVE) {
            return $this->rooms->resolveId($number, $kind);
        }

        return LiveStream::query()->whereKey($number)->exists() ? $number : null;
    }

    public function publish(int $roomId, int $senderId, array $frames, string $kind = self::KIND_ROOM): void
    {
        if ($kind !== self::KIND_LIVE) {
            $this->rooms->publish($roomId, $senderId, $frames, $kind);

            return;
        }

        dispatchRoomFrame(new SendStreamDataJob($roomId, $senderId, $frames));
    }

    /** only a stream that is on air takes a gift: an ended one does not grow */
    private function grow(int $streamId, int|float $amount): void
    {
        $by = (int) round($amount);
        // one atomic statement for both totals
        LiveStream::query()->whereKey($streamId)->where('is_live', true)->update([
            'session' => DB::raw('session + ' . $by),
            'diamonds' => DB::raw('diamonds + ' . $by),
        ]);
    }

    /** a running stream by its own id or by its host's, as the send looks a room up */
    private function stream(?int $ownerUid, ?int $streamId): ?GiftRoom
    {
        $query = LiveStream::query()->where('is_live', true);
        if ($streamId !== null) {
            $query->whereKey($streamId);
        } elseif ($ownerUid !== null) {
            $query->where('owner_id', $ownerUid);
        } else {
            return null;
        }
        $stream = $query->first();

        return $stream === null ? null : $this->view($stream);
    }

    private function streamById(int $streamId): ?GiftRoom
    {
        $stream = LiveStream::query()->whereKey($streamId)->first();

        return $stream === null ? null : $this->view($stream);
    }

    private function view(LiveStream $stream): GiftRoom
    {
        return new GiftRoom(
            id: (int) $stream->id,
            uid: (int) $stream->owner_id,
            type: self::TYPE,
            mode: null,
            name: (string) $stream->title,
            cover: (string) ($stream->cover ?? ''),
            hasPassword: false,
            passwordSet: false,
            charismaOn: false,
            session: (int) $stream->session,
            lifetimeDiamonds: (int) $stream->diamonds,
            model: $stream,
            owner: static fn (): string|int => $stream->owner?->uid ?: 0,
            kind: self::KIND_LIVE,
        );
    }
}
