<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Gifts\Services;

use App\Support\FeatureCalls;
use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\LengthAwarePaginator as Page;

/**
 * What the rooms read from the gift ledger. The ledger is the gifts' (they answer `gift_ledger.logs`, a read-only query over it); which
 * rows are a room's, which column names the room and its owner, and what a room asks of those rows are the rooms' own, so the questions
 * live here. A server without the gifts has no ledger: every answer is empty or zero.
 */
final class RoomGiftLedger
{
    private static function logs(): ?object
    {
        return FeatureCalls::call('gift_ledger.logs', null);
    }

    /**
     * One room's senders, biggest first: rows {sender_id, exp}; a zero total is left out; the window applies only when both ends are given.
     *
     * @return list<object>
     */
    public static function senders(int $roomId, ?DateTimeInterface $from, ?DateTimeInterface $to, int $limit): array
    {
        $query = self::logs()?->where('room_id', $roomId);
        if ($query === null) {
            return [];
        }
        if ($from !== null && $to !== null) {
            $query = $query->whereBetween('created_at', [$from, $to]);
        }

        return $query->selectRaw('SUM(giftPrice) as exp, sender_id')
            ->groupBy('sender_id')
            ->orderByRaw('exp desc')
            ->limit($limit)
            ->get()
            ->reject(fn ($row) => $row->exp == 0)
            ->map(fn ($row) => (object) ['sender_id' => $row->sender_id, 'exp' => $row->exp])
            ->values()
            ->all();
    }

    /** Everything sent in a room between two moments (SUM of giftPrice, lucky gifts included as their rows carry them). */
    public static function roomTotal(int $roomId, DateTimeInterface $from, DateTimeInterface $to): float
    {
        $query = self::logs();

        return $query === null ? 0.0 : (float) $query->where('room_id', $roomId)->whereBetween('created_at', [$from, $to])->sum('giftPrice');
    }

    /**
     * One room's board between two moments, biggest first: rows {member_id, exp}, a zero total left out. `$side` is who the rows are of: 'sender'
     * (what each one sent, coins) or 'receiver' (what each one was given, the diamonds).
     *
     * @return list<object>
     */
    public static function board(int $roomId, string $side, DateTimeInterface $from, DateTimeInterface $to, int $limit): array
    {
        $column = $side === 'receiver' ? 'receiver_id' : 'sender_id';
        $query = self::logs();
        if ($query === null) {
            return [];
        }

        return $query->where('room_id', $roomId)->whereBetween('created_at', [$from, $to])
            ->selectRaw("{$column} as member_id, SUM(giftPrice) as exp")
            ->groupBy($column)
            ->havingRaw('SUM(giftPrice) > 0')
            ->orderByRaw('exp desc')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => (object) ['member_id' => (int) $row->member_id, 'exp' => (float) $row->exp])
            ->values()
            ->all();
    }

    /**
     * What every room received between two moments, room id => value, in one grouped read (a room with nothing is absent).
     *
     * @return array<int, float>
     */
    public static function monthTotalsByRoom(DateTimeInterface $from, DateTimeInterface $to): array
    {
        $query = self::logs();
        if ($query === null) {
            return [];
        }

        return $query->where('room_id', '>', 0)->whereBetween('created_at', [$from, $to])
            ->selectRaw('room_id, SUM(giftPrice) as total')
            ->groupBy('room_id')
            ->pluck('total', 'room_id')
            ->map(fn ($total) => (float) $total)
            ->all();
    }

    /** What one user sent (or was given) in a room between two moments. */
    public static function memberTotal(int $roomId, string $side, int $userId, DateTimeInterface $from, DateTimeInterface $to): float
    {
        $query = self::logs();

        return $query === null ? 0.0 : (float) $query->where('room_id', $roomId)->where($side === 'receiver' ? 'receiver_id' : 'sender_id', $userId)
            ->whereBetween('created_at', [$from, $to])->sum('giftPrice');
    }

    /**
     * What each of some rooms received between two moments, room id => value (a room that received nothing is absent): the live team PK
     * scores a match with it.
     *
     * @param  list<int>  $roomIds
     * @return array<int, float>
     */
    public static function totals(array $roomIds, $from, $to): array
    {
        $query = self::logs();
        if ($query === null) {
            return [];
        }

        return $query->whereIn('room_id', $roomIds)
            ->where('created_at', '>=', $from)
            ->where('created_at', '<=', $to)
            ->selectRaw('room_id, SUM(giftPrice) as total')
            ->groupBy('room_id')
            ->pluck('total', 'room_id')
            ->map(fn ($total) => (float) $total)
            ->all();
    }

    /** The sender who gave most to a room owner over all time: `sender_id`, `total` (null when nobody gave). */
    public static function topSenderOfOwner(int $ownerId): ?object
    {
        return self::logs()?->selectRaw('sender_id, SUM(giftPrice) AS total')
            ->where('roomowner_id', $ownerId)
            ->groupBy('sender_id')
            ->orderByDesc('total')
            ->first();
    }

    /**
     * The gifts a user received in rooms of one type ('live' or 'audio'), one row per (sender, room, gift, moment) with `total` =
     * SUM(giftPrice), newest first, paged; each row carries its room, sender and gift. The window applies only when BOTH ends are given.
     */
    public static function listReceived(int $userId, ?DateTimeInterface $from, ?DateTimeInterface $to, int $perPage, int $page, string $type): LengthAwarePaginator
    {
        if (! in_array($type, ['live', 'audio'], true)) {
            throw new \InvalidArgumentException('type must be live or audio');
        }
        $query = self::logs();
        if ($query === null) {
            return new Page([], 0, $perPage, $page);
        }

        return $query
            ->where('receiver_id', $userId)
            ->when($from !== null && $to !== null, fn ($q) => $q->whereBetween('created_at', [$from, $to]))
            ->whereHas('room', fn ($q) => $q->where('type', $type))
            ->selectRaw('sender_id, room_id, created_at, giftId, SUM( giftPrice) AS total')
            ->groupBy('sender_id', 'room_id', 'giftId', 'created_at')
            ->orderByDesc('created_at')
            ->with(['room', 'sender', 'gift'])
            ->paginate($perPage, ['*'], 'page', $page);
    }
}
