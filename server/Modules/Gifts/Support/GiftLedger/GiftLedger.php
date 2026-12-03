<?php

declare(strict_types=1);

namespace Modules\Gifts\Support\GiftLedger;

use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * PORT-GL - what the base reads from (and closes in) the gift ledger (gift_logs) without naming the gifts feature. The gifts
 * feature binds the real one; a base without it registers no `gift_ledger.*` call, and each asking feature answers its own default (zeros and empty lists). Money is READ here, never
 * moved: every method is a sum, a ranking or the is_finished flag of rows that were already written.
 *
 * An implementation keeps no state (a worker lives for thousands of requests) and answers with the same query shape and
 * index as the call sites it replaced (receiver_id, sender_id, giftPrice).
 */
interface GiftLedger
{
    public const SIDE_SENDER = 'sender';
    public const SIDE_RECEIVER = 'receiver';
    /** the board of the OWNERS of the places gifts are sent at (the owner column of the ledger, see LedgerNames), class 3 of the ranking */
    public const SIDE_PLACE_OWNER = LedgerNames::OWNER_SIDE;
    /** the board of the AGENCIES (gift_logs.agency_id), class 5 of the ranking */
    public const SIDE_AGENCY = 'agency';

    /**
     * A READ-ONLY query on the ledger rows for the reads the methods below do not cover (a report, a board, an event's window): the
     * rows of gift_logs as the gifts feature's own model, chain it like an Eloquent builder (where, whereBetween, selectRaw, groupBy,
     * with('sender', 'receiver', 'gift'), paginate, ...). It is never written through: the gifts feature is the ledger's only
     * writer. A base without the gifts feature answers an empty query: every read answers nothing and no SQL is sent.
     */
    public function logs(): object;

    /**
     * SUM(giftPrice) the user received. `$agencyId` narrows to rows of that agency (COALESCE(agency_id, 0) = ?); `$from`/`$to`
     * are an inclusive created_at window, either side open.
     */
    public function receivedTotal(int $userId, ?int $agencyId = null, ?DateTimeInterface $from = null, ?DateTimeInterface $to = null): int;

    /** SUM(giftPrice) the user sent (all time). */
    public function sentTotal(int $userId): int;

    /**
     * SUM(giftPrice) received, per user; a user with no rows is present with 0.
     *
     * @param  list<int>  $userIds
     * @return array<int, int>
     */
    public function receivedTotals(array $userIds): array;

    /**
     * The `$n` users who sent this receiver the most, biggest first.
     *
     * @return list<array{sender_id: int, total: int}>
     */
    public function topSenders(int $receiverId, int $n): array;

    /**
     * The `$n` gifts this receiver got the most of (by value), biggest first; the empty gift (id 0) and deleted gifts are left out.
     *
     * @return list<array{gift_id: int, total: int}>
     */
    public function topGifts(int $receiverId, int $n): array;

    /** The app profit coins from gifts inside the window. */
    public function appProfitCoins(?DateTimeInterface $from, ?DateTimeInterface $to): float;

    /**
     * Marks this receiver's (optionally one agency's) open rows finished (is_finished = 1), as the agency payout does.
     * The only write on this interface. Returns the rows closed.
     */
    public function closeAgencyLogs(int $receiverId, ?int $agencyId): int;

    /** The name of the gift a gift_logs row was for (the gift's own name), '' when the row or its gift is gone. */
    public function giftName(int $giftLogId): string;

    /**
     * The rows the diamonds migration left with no gift, no place and no sender (giftId = 0, owner column = 0, sender_id = 0), by id.
     * Read only: it is the candidate list of diamonds:purge-synthetic-rows, which deletes nothing.
     *
     * @return list<array{id: int, receiver_id: int, gift_price: int, created_at: string}>
     */
    public function syntheticRows(): array;

    /**
     * The diamonds carried forward by the remaining-diamonds conversion, as the one row it has always written (giftId = 0,
     * owner column = 0, sender_id = 0, giftNum = 1, giftPrice = $diamonds). With `$at` the row also carries the host's agency and is
     * dated `$at` (a sub-monthly window); without it, neither.
     *
     * MONEY, WRITE. Idempotent on `$idempotencyKey` (^[a-z0-9:_.-]{1,249}$, else InvalidArgumentException: the column compares case-insensitively): the key is kept in gift_logs.source_type as 'carry:<key>' and a second call
     * with the same receiver and key writes nothing and answers the id of the first row. There is NO unique index behind it (no
     * ALTER on gift_logs, owner decision), so the guarantee is the CALLER'S lock: the caller must hold the receiver's users row
     * `FOR UPDATE` inside its own transaction when it calls (RemainingDiamondUsersCommand::processDiamonds does:
     * User::whereKey()->lockForUpdate() before the carry). Two calls with the same key that do not share that lock can both write.
     * No transaction is opened here.
     *
     * @return int the gift_logs id of the carry row (the existing one on a replay)
     */
    public function recordCarry(int $receiverId, int $diamonds, ?int $agencyId, ?DateTimeInterface $at, string $idempotencyKey): int;

    /**
     * An agency's month board: each receiver (side 'receiver') or sender (side 'sender') with the SUM of the gifts' price as `exp`, the
     * person loaded on the row, biggest first, paginated.
     */
    public function agencyBoard(string $side, DateTimeInterface $from, DateTimeInterface $to, int $agencyId, int $perPage, ?int $page): LengthAwarePaginator;

    /** What a user received today in `receiver_obtain` (the calendar day of the server). */
    public function receivedObtainToday(int $userId): float;

    /** The price of what a user received on one day, inside the window [from, to]. */
    public function receivedPriceOnDay(int $userId, DateTimeInterface $from, DateTimeInterface $to, string|DateTimeInterface $day): float;

    /** The price of what all these users received this calendar month. */
    public function receivedPriceThisMonth(array $userIds): float;

    /** A host's gifts per day inside the window, for one agency: rows with `diamonds` and `date`, oldest first. */
    public function receivedPerDay(int $userId, ?int $agencyId, DateTimeInterface $from, DateTimeInterface $to): \Illuminate\Support\Collection;

    /** What a user received on one day: a row with `receiver_id` and `total`, or null. */
    public function receivedOnDay(int $userId, string|DateTimeInterface $day): ?object;

    /**
     * The events feature's board (weekly star, period event, PK event): the users on one side of the gifts sent inside the window, most
     * first, as `[id, total]` rows, `$limit` of them (0 = all). `$giftIds` keeps only those gifts (null = any gift, an empty list = no
     * rows); `$pkOnly` keeps the gifts sent during a PK. SIDE_PLACE_OWNER leaves the rows with no place owner (id 0) out, as the events
     * always did; SIDE_AGENCY is not an events side. The window is the inclusive created_at range, dates or strings. A zero total is kept.
     * `total` is the SUM exactly as the database answers it (a decimal string, '1234.00'): the events cast it as they always did.
     *
     * @param  list<int>|null  $giftIds
     * @return list<array{id: int, total: string}>
     */
    public function eventBoard(string $side, DateTimeInterface|string $from, DateTimeInterface|string $to, ?array $giftIds, bool $pkOnly, int $limit): array;

    /** One user's total on the same board as eventBoard() (0 when he has no rows). */
    public function eventTotal(string $side, int $id, DateTimeInterface|string $from, DateTimeInterface|string $to, ?array $giftIds, bool $pkOnly): int;

    /**
     * The totals of the board strictly above `$total`, one per user, as decimal strings (the rank of a user is their count + 1, the gap
     * to the next place is `min() - $total`).
     *
     * @param  list<int>|null  $giftIds
     * @return list<string>
     */
    public function eventTotalsAbove(string $side, DateTimeInterface|string $from, DateTimeInterface|string $to, ?array $giftIds, bool $pkOnly, int $total): array;
}
