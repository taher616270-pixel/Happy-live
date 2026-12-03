<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Gifts\Support;

use Carbon\Carbon;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\VoiceRooms\Gifts\Services\RoomGiftLedger;

/**
 * Room Rank: the number beside the cup in the room header, on the room cards and in the gift frames. It is what was sent in the room THIS
 * MONTH (the app's calendar month), lucky gifts included, and it is the same figure as the "monthly" tab of the room's rank sheet: both read
 * the gift ledger over the same window, and this class keeps a counter of that window so a gift does not run a SUM over the ledger.
 *
 * What moves the counter is a gift that is IN the ledger: {@see applySent()} is called after the commit that wrote it (the GiftSent event),
 * once per send (the send's batch key is remembered, so a retried send and a re-delivered event count once), and a send that rolled back never
 * reaches it. The counter is kept in hundredths, so a price with a fraction (a lucky host cut) adds up the way the SUM of the ledger does.
 * A key that is not there (a new month, a flushed cache) is rebuilt from the ledger; the sheet's monthly tab and the hourly reconcile
 * ({@see reconcile()}) write the counter from the ledger too, so whatever was lost between a commit and its event is put right.
 * A period instead of the month means changing {@see window()} and nothing else.
 */
final class RoomRank
{
    private const TTL = 3_456_000;

    private const APPLIED_TTL = 172_800;

    /** The counter is kept in hundredths of a coin. */
    private const SCALE = 100;

    /**
     * The window the rank counts: the app's current month.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function window(?Carbon $at = null): array
    {
        $at = $at ? $at->copy() : Carbon::now();

        return [$at->copy()->startOfMonth(), $at->copy()->endOfMonth()];
    }

    private static function key(int $roomId): string
    {
        return 'voice_rooms:room_rank:' . $roomId . ':' . self::window()[0]->format('Ym');
    }

    /** Runs `$fn` with the room's counter held by nobody else. A store with no locks, or a lock that does not come, runs it anyway: the reconcile puts right what that costs. */
    private static function locked(int $roomId, Closure $fn): mixed
    {
        try {
            return Cache::lock('voice_rooms:room_rank_lock:' . $roomId, 10)->block(5, $fn);
        } catch (LockTimeoutException | \BadMethodCallException) {
            return $fn();
        }
    }

    private static function store(int $roomId, float $total): int
    {
        Cache::put(self::key($roomId), (int) round($total * self::SCALE), self::TTL);

        return (int) round($total);
    }

    private static function fromLedger(int $roomId): float
    {
        [$from, $to] = self::window();

        return RoomGiftLedger::roomTotal($roomId, $from, $to);
    }

    /**
     * A send of `$amount` (the sum of its ledger rows) was committed in the room. Counted once per `$batchKey`.
     *
     * @return bool true when this call counted it
     */
    public static function applySent(string $batchKey, int $roomId, int|float $amount): bool
    {
        if ($roomId <= 0 || $amount <= 0) {
            return false;
        }

        if (! Cache::add('voice_rooms:room_rank_applied:' . $batchKey, 1, self::APPLIED_TTL)) {
            return false;
        }

        self::locked($roomId, function () use ($roomId, $amount): void {
            if (! Cache::has(self::key($roomId))) {
                // no counter: it is built from the ledger, which already holds this send's rows
                self::store($roomId, self::fromLedger($roomId));

                return;
            }

            Cache::increment(self::key($roomId), (int) round($amount * self::SCALE));
        });

        return true;
    }

    /** The room's rank now. */
    public static function value(int $roomId): int
    {
        $raw = Cache::get(self::key($roomId));

        return $raw === null ? self::rebuild($roomId) : (int) round(((int) $raw) / self::SCALE);
    }

    /** Writes the counter from the ledger (the sheet's monthly sum when it has it). */
    public static function rebuild(int $roomId, ?float $total = null): int
    {
        return (int) self::locked($roomId, fn (): int => self::store($roomId, $total ?? self::fromLedger($roomId)));
    }

    /**
     * Writes every room's counter of the month from the ledger, one grouped read for all the rooms; an open room with no gift gets zero.
     *
     * @return int how many rooms were written
     */
    public static function reconcile(): int
    {
        [$from, $to] = self::window();
        $totals = RoomGiftLedger::monthTotalsByRoom($from, $to);
        foreach ($totals as $roomId => $total) {
            self::rebuild((int) $roomId, (float) $total);
        }

        // an open room with no gift this month is written as zero too: with no line the list ran one SUM over the ledger for it on every request
        // until a line was written (the first request of a month, or after a flushed cache)
        $written = count($totals);
        DB::table('rooms')->where('room_status', 1)->select('id')->orderBy('id')->chunkById(500, function ($rooms) use ($totals, &$written): void {
            foreach ($rooms as $room) {
                // `add`: written only when there is no line. A gift that landed after the ledger read has made its own line (or moved it), and a zero must not cover it
                if (! array_key_exists((int) $room->id, $totals) && Cache::add(self::key((int) $room->id), 0, self::TTL)) {
                    $written++;
                }
            }
        });

        return $written;
    }
}
