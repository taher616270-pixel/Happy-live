<?php

declare(strict_types=1);

namespace Modules\Events\Support;

use App\Models\User;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Fluent;

/**
 * The gift boards the gift events rank on (weekly star: who sent the most, PK: who received / sent / owns the place), asked from the gifts
 * feature through the gift_ledger.* calls and dressed with the users, so the pages and the winners commands never read gift_logs themselves.
 * Without the gifts feature every board is empty and every total zero.
 *
 * A board row is a Fluent with the id under its column (sender_id, receiver_id or the place owner's column), `totalGiftNum` (the SUM exactly as the
 * ledger answers it), and the user under the side's name (sender, receiver, roomOwner; null when the user is gone).
 */
final class GiftBoards
{
    /** side => [id column, relation name] */
    private const SIDES = [
        'sender' => ['sender_id', 'sender'],
        'receiver' => ['receiver_id', 'receiver'],
        'place_owner' => ['roomowner_id', 'roomOwner'],
    ];

    /**
     * @param  list<int>|null  $giftIds  null = any gift
     * @param  array<int|string, mixed>  $userWith  eager loads for the users of the rows
     * @param  list<string>|null  $userColumns  columns of the users to read (null = all)
     * @return Collection<int, Fluent>
     */
    public static function top(string $side, DateTimeInterface|string $from, DateTimeInterface|string $to, ?array $giftIds, bool $pkOnly, int $limit, array $userWith = [], ?array $userColumns = null): Collection
    {
        [$column, $relation] = self::SIDES[$side];

        $rows = \App\Support\FeatureCalls::call('gift_ledger.event_board', [], $side, $from, $to, $giftIds, $pkOnly, $limit);
        if ($rows === []) {
            return collect();
        }

        $users = User::query()
            ->when($userColumns !== null, fn ($q) => $q->select($userColumns))
            ->with($userWith)
            ->whereIn('id', array_column($rows, 'id'))
            ->get()
            ->keyBy('id');

        return collect($rows)->map(fn (array $row) => new Fluent([
            $column => $row['id'],
            'totalGiftNum' => $row['total'],
            $relation => $users->get($row['id']),
        ]));
    }

    /**
     * The board's rows with no user read: `[['id' => user id, 'total' => the SUM as the ledger answers it], ...]`, best first. For a page that lists
     * several boards and dresses all of them with ONE read of the users (top() reads the users of its own board).
     *
     * @param  list<int>|null  $giftIds  null = any gift
     * @return list<array{id:int,total:int|float|string}>
     */
    public static function ranked(string $side, DateTimeInterface|string $from, DateTimeInterface|string $to, ?array $giftIds, bool $pkOnly, int $limit): array
    {
        return array_values(\App\Support\FeatureCalls::call('gift_ledger.event_board', [], $side, $from, $to, $giftIds, $pkOnly, $limit));
    }

    /** one user's own total on a board (whole units, as the pages always summed it) */
    public static function totalOf(string $side, int $id, DateTimeInterface|string $from, DateTimeInterface|string $to, ?array $giftIds, bool $pkOnly = false): int
    {
        return \App\Support\FeatureCalls::call('gift_ledger.event_total', 0, $side, $id, $from, $to, $giftIds, $pkOnly);
    }

    /**
     * Where a user stands on a board: `total`, `rank` (1 = first, null when he has sent nothing) and `gap` (what the user ahead has more,
     * null for the first).
     *
     * @return array{total: int, rank: ?int, gap: ?int}
     */
    public static function standing(string $side, int $id, DateTimeInterface|string $from, DateTimeInterface|string $to, ?array $giftIds, bool $pkOnly = false): array
    {
        $total = self::totalOf($side, $id, $from, $to, $giftIds, $pkOnly);
        if ($total <= 0) {
            return ['total' => 0, 'rank' => null, 'gap' => null];
        }

        $higher = \App\Support\FeatureCalls::call('gift_ledger.event_totals_above', [], $side, $from, $to, $giftIds, $pkOnly, $total);
        $rank = count($higher) + 1;

        return ['total' => $total, 'rank' => $rank, 'gap' => $rank > 1 ? (int) min($higher) - $total : null];
    }
}
