<?php

namespace Modules\AgencyApp\Services\Earnings;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The salary engine's close bookkeeping (voice-room/meow-live-backend#210):
 * which months are closed, and which hosts a closing pass lost for which
 * window. In the database, never the cache - a panel action flushes the cache
 * whole, and this is money state (see the 2026_09_25_100000 migration).
 *
 * Every write is an insert or an update by the table's unique key, made by a
 * caller holding the salary engine lock (UpdateUserSalaries::LOCK).
 */
final class TargetEarningCloseLedger
{
    public const STATUS_CLOSED = 'closed';

    public const STATUS_TRACKING_START = 'tracking_start';

    /**
     * The first month whose close is tracked, "Y-m": the earliest row in
     * target_earning_month_closes (the migration writes the month it ran in). A table
     * somebody emptied starts tracking again from the current month, never
     * from an earlier one - that would replay months already paid.
     */
    public static function trackedSince(CarbonInterface $now): string
    {
        $first = DB::table('target_earning_month_closes')->orderBy('year')->orderBy('month')->first(['year', 'month']);

        if ($first === null) {
            DB::table('target_earning_month_closes')->insertOrIgnore([
                'year'       => (int) $now->year,
                'month'      => (int) $now->month,
                'status'     => self::STATUS_TRACKING_START,
                'closed_at'  => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return $now->format('Y-m');
        }

        return sprintf('%04d-%02d', $first->year, $first->month);
    }

    public static function isMonthClosed(int $month, int $year): bool
    {
        return DB::table('target_earning_month_closes')
            ->where(['year' => $year, 'month' => $month, 'status' => self::STATUS_CLOSED])
            ->exists();
    }

    public static function markMonthClosed(int $month, int $year): void
    {
        $now = now();

        DB::table('target_earning_month_closes')->updateOrInsert(
            ['year' => $year, 'month' => $month],
            ['status' => self::STATUS_CLOSED, 'closed_at' => $now, 'created_at' => $now, 'updated_at' => $now]
        );
    }

    /**
     * The window a closing pass ran on, as the engine resolves it.
     *
     * @return array{0: CarbonInterface, 1: CarbonInterface}
     */
    public static function window(int $month, int $year, ?CarbonInterface $anchor, string $periodType): array
    {
        return $anchor !== null
            ? AgencyTargetPeriod::bounds($anchor, $periodType)
            : AgencyTargetPeriod::boundsForMonth($month, $year, $periodType);
    }

    /**
     * Record hosts a closing pass lost. A host already open for the window
     * keeps his attempts; one settled or given up on before is open again.
     *
     * @param array<int, string> $failures user id => error
     */
    public static function recordUnsettled(int $month, int $year, ?CarbonInterface $anchor, string $periodType, array $failures): void
    {
        [$start, $end] = self::window($month, $year, $anchor, $periodType);
        $now = now();

        // The agency each host is in at the moment he is lost - the agency the
        // closed window was earned in (the pass priced him against it).
        $agencies = DB::table('users')->whereIn('id', array_keys($failures))->pluck('agency_id', 'id');

        foreach ($failures as $userId => $error) {
            $key = [
                'user_id'      => (int) $userId,
                'window_start' => $start->format('Y-m-d'),
                'period_type'  => $periodType,
            ];

            $existing = DB::table('target_earning_unsettled_hosts')->where($key)->first(['id', 'settled_at', 'gave_up_at']);

            $values = [
                'agency_id'  => isset($agencies[$userId]) ? (int) $agencies[$userId] : null,
                'window_end' => $end->format('Y-m-d'),
                'month'      => $month,
                'year'       => $year,
                'anchor'     => $anchor?->format('Y-m-d H:i:s'),
                'last_error' => mb_substr($error, 0, 2000),
                'gave_up_at' => null,
                'settled_at' => null,
                'updated_at' => $now,
            ];

            if ($existing === null) {
                DB::table('target_earning_unsettled_hosts')->insert($key + $values + ['attempts' => 0, 'created_at' => $now]);
            } else {
                if ($existing->settled_at !== null || $existing->gave_up_at !== null) {
                    $values['attempts'] = 0;
                }

                DB::table('target_earning_unsettled_hosts')->where('id', $existing->id)->update($values);
            }
        }
    }

    /** Open rows: not settled, not given up on. */
    public static function open(): Collection
    {
        return DB::table('target_earning_unsettled_hosts')
            ->whereNull('settled_at')
            ->whereNull('gave_up_at')
            ->orderBy('id')
            ->get();
    }

    /** Given up on and still unsettled - the record the morning report shows. */
    public static function gaveUp(): Collection
    {
        return DB::table('target_earning_unsettled_hosts')
            ->whereNotNull('gave_up_at')
            ->whereNull('settled_at')
            ->orderBy('id')
            ->get();
    }

    /** @param array<int, int> $ids row ids */
    public static function markSettled(array $ids): void
    {
        if ($ids === []) {
            return;
        }

        DB::table('target_earning_unsettled_hosts')->whereIn('id', $ids)->update(['settled_at' => now(), 'updated_at' => now()]);
    }

    /** The reason on the record, nothing else about it changed. */
    public static function flag(int $id, string $reason): void
    {
        DB::table('target_earning_unsettled_hosts')->where('id', $id)->update([
            'last_error' => mb_substr($reason, 0, 2000),
            'updated_at' => now(),
        ]);
    }

    public static function markFailedAttempt(int $id, int $attempts, string $error, bool $giveUp): void
    {
        DB::table('target_earning_unsettled_hosts')->where('id', $id)->update([
            'attempts'   => $attempts,
            'last_error' => mb_substr($error, 0, 2000),
            'gave_up_at' => $giveUp ? now() : null,
            'updated_at' => now(),
        ]);
    }

    /**
     * Why this host cannot be settled for this closed window by the engine,
     * or null when he can (#210, fourth review, M1).
     *
     * A closed tiered window belongs to the agency it was earned in (owner's
     * rule, M8: only a unit completed in the new agency pays the new agency).
     * The engine prices a host against the agency he is in NOW - his row, his
     * diamonds for that agency, the agency and BD shares - so after a transfer
     * it would write a $0 row under the new agency and nothing under the one
     * that is owed, and the record would read settled. It is refused instead.
     *
     * Known agency (recorded when he was lost): he must still be in it.
     * Unknown (no record, or a row from before agency_id existed): he must
     * have joined his current agency no later than the window's last day.
     */
    public static function agencyMismatch(int $userId, int $currentAgencyId, ?int $recordedAgencyId, string $windowEnd): ?string
    {
        if ($recordedAgencyId !== null) {
            return $recordedAgencyId === $currentAgencyId
                ? null
                : sprintf(
                    'host moved agency (%d -> %d) after the window; the window belongs to agency %d - settle manually for agency %d',
                    $recordedAgencyId,
                    $currentAgencyId,
                    $recordedAgencyId,
                    $recordedAgencyId
                );
        }

        $joined = DB::table('users_joined_agencies')
            ->where('user_id', $userId)
            ->where('agency_id', $currentAgencyId)
            ->orderByDesc('join_date')
            ->value('join_date');

        if ($joined !== null && substr((string) $joined, 0, 10) > $windowEnd) {
            return sprintf(
                'host joined agency %d on %s, after the window ended %s; the window was earned elsewhere - settle manually',
                $currentAgencyId,
                substr((string) $joined, 0, 10),
                $windowEnd
            );
        }

        return null;
    }

    public static function windowClose(string $periodType, string $windowStart): ?object
    {
        return DB::table('target_earning_window_closes')
            ->where(['period_type' => $periodType, 'window_start' => $windowStart])
            ->first();
    }

    /** A pass is starting on this window: 'running' until markWindowClosed(). */
    public static function claimWindow(string $periodType, string $windowStart, string $windowEnd): void
    {
        $now = now();
        $existing = self::windowClose($periodType, $windowStart);

        if ($existing === null) {
            DB::table('target_earning_window_closes')->insert([
                'period_type'  => $periodType,
                'window_start' => $windowStart,
                'window_end'   => $windowEnd,
                'status'       => 'running',
                'runs'         => 1,
                'started_at'   => $now,
                'created_at'   => $now,
                'updated_at'   => $now,
            ]);

            return;
        }

        DB::table('target_earning_window_closes')->where('id', $existing->id)->update([
            'status'     => 'running',
            'runs'       => (int) $existing->runs + 1,
            'started_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public static function markWindowClosed(string $periodType, string $windowStart, string $windowEnd): void
    {
        $now = now();
        $values = ['window_end' => $windowEnd, 'status' => self::STATUS_CLOSED, 'closed_at' => $now, 'updated_at' => $now];
        $existing = self::windowClose($periodType, $windowStart);

        if ($existing === null) {
            DB::table('target_earning_window_closes')->insert(['period_type' => $periodType, 'window_start' => $windowStart, 'runs' => 0, 'created_at' => $now] + $values);
        } else {
            DB::table('target_earning_window_closes')->where('id', $existing->id)->update($values);
        }
        // a weekly window just closed is read by the next ones (TargetPeriod): this process reads it again
        \Modules\AgencyApp\Support\TargetPeriod::forgetSettled();
    }

    public static function anchorOf(object $row): ?CarbonInterface
    {
        return $row->anchor !== null ? Carbon::parse($row->anchor, config('app.timezone')) : null;
    }
}
