<?php

namespace Modules\AgencyApp\Services\Earnings;

use App\Support\Boundaries;
use Modules\AgencyApp\Support\TargetPeriod;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * "والعدّاد يرجع صفر" (owner's final rule) - the write side, run
 * SYNCHRONOUSLY inside the SAME transaction as
 * TargetController::closeOpenTieredWindowsForLadderChange()'s close and the
 * new generation's write (ninth adversarial review, 2026-09-24, CRITICAL-A -
 * see that method's own docblock for why moving this back inline, after the
 * sixth-pass review had moved it OUT for the opposite reason, is correct
 * this time: it is now scoped to the handful of hosts that method just
 * found, not the whole platform).
 *
 * THE NON-NEGOTIABLE INVARIANT THIS EXISTS TO HOLD: no UserTargetEarning row may
 * ever be is_finished = 1 with closed_by = ladder_changed while the offset
 * that makes netDiamondsForWindow() price it correctly under the NEW ladder
 * has not been written - not even for one instant. Running inside the
 * caller's own DB::transaction() makes this a guarantee the database engine
 * itself enforces: if this throws, the whole transaction (the close, the new
 * generation, this offset) rolls back together, so the closed-without-an-
 * offset state this class exists to prevent can never be observed by any
 * other connection, ever - not "usually", not "unless the queue is down".
 *
 * SCOPED TO $affectedHosts (empty on the common case: no host was mid-window
 * when the edit landed - this is then a no-op, zero queries). Each pair is
 * (user_id, agency_id) exactly as closeOpenTieredWindowsForLadderChange()
 * found it from the rows it just closed - never re-derived from a broader
 * "every currently-earning host" scan, which is what made the sixth-pass
 * version of this an unindexed, platform-wide, lock-heavy statement
 * (HIGH-C, ninth review: monthly_diamond_receives EXPLAIN showed type ALL,
 * key NULL with no supporting index). Filtering to `user_id IN (...)` on a
 * handful of ids turns the same query into a seek against
 * idx_user_agency_month_year (user_id, agency_id, month, year).
 */
class TargetLadderCounterReset
{
    /**
     * @param array<int, array{user_id: int, agency_id: int}> $affectedHosts
     */
    public static function apply(array $affectedHosts, Carbon $editedAt, string $periodType): void
    {
        if ($affectedHosts === []) {
            return;
        }

        // (user_id, agency_id) PAIRS, never a flattened user_id list (measured
        // defect, 2026-09-24): a host with rows in TWO agencies this month
        // (an agency change mid-month) has $affectedHosts naming only the ONE
        // pair the edit actually closed, but a bare `user_id IN (...)` filter
        // below used to match his OTHER agency's row too - offsetting, and so
        // zeroing, diamonds in a window this ladder edit never touched.
        $pairs = array_values(array_unique(array_map(
            static fn (array $host): string => $host['user_id'] . ':' . $host['agency_id'],
            $affectedHosts
        )));
        $pairs = array_map(
            static fn (string $pair): array => array_map('intval', explode(':', $pair)),
            $pairs
        );

        if ($periodType === TargetPeriod::MONTHLY) {
            self::resetMonthly($pairs, $editedAt);

            return;
        }

        [$windowStart, $windowEnd] = AgencyTargetPeriod::bounds($editedAt);
        self::resetSubMonthly($pairs, $windowStart, $windowEnd, $editedAt);
    }

    /**
     * EXISTS, and `(user_id, agency_id) IN (...)` over PAIRS, never a bare
     * `user_id IN (...)` (CRITICAL-1, HIGH-C, and the pair defect above
     * together): the filter must match exactly the (host, agency) window
     * HostEarningsService::calculateRegularTarget() actually priced and
     * closeOpenTieredWindowsForLadderChange() actually closed - agency_id != 0
     * (a host is a member, whatever else he owns) - and must never touch a row outside the handful of
     * (host, agency) windows this ladder edit actually closed, including a
     * DIFFERENT agency row for the same host in the same month.
     */
    private static function resetMonthly(array $pairs, Carbon $editedAt): void
    {
        $today = Boundaries::today($editedAt);
        $monthStart = Boundaries::today(Boundaries::range(Boundaries::MONTH, $editedAt)[0]);
        $monthEnd = Boundaries::today(Boundaries::window(Boundaries::MONTH, $editedAt)[1]);
        $pairPlaceholders = implode(',', array_fill(0, count($pairs), '(?,?)'));
        $pairBindings = array_merge(...$pairs);

        DB::statement(
            'INSERT INTO target_ladder_diamond_offsets (user_id, agency_id, offset_date, diamonds, created_at, updated_at)'
            . ' SELECT mdr.user_id, mdr.agency_id, ?,'
            . ' (mdr.monthly_diamond_received - COALESCE(lo.total, 0) - COALESCE(uo.total, 0)),'
            . ' NOW(), NOW()'
            . ' FROM monthly_diamond_receives mdr'
            . ' LEFT JOIN ('
            . '   SELECT user_id, agency_id, SUM(diamonds) AS total FROM target_ladder_diamond_offsets'
            . '   WHERE offset_date BETWEEN ? AND ? GROUP BY user_id, agency_id'
            . ' ) lo ON lo.user_id = mdr.user_id AND lo.agency_id = mdr.agency_id'
            . ' LEFT JOIN ('
            . '   SELECT user_id, agency_id, SUM(diamonds) AS total FROM unit_target_diamond_offsets'
            . '   WHERE offset_date BETWEEN ? AND ? GROUP BY user_id, agency_id'
            . ' ) uo ON uo.user_id = mdr.user_id AND uo.agency_id = mdr.agency_id'
            . " WHERE mdr.month = ? AND mdr.year = ? AND mdr.agency_id != 0 AND (mdr.user_id, mdr.agency_id) IN ({$pairPlaceholders})"
            . '   AND mdr.monthly_diamond_received > (COALESCE(lo.total, 0) + COALESCE(uo.total, 0))'
            . ' ON DUPLICATE KEY UPDATE diamonds = diamonds + VALUES(diamonds), updated_at = NOW()',
            [
                $today, $monthStart, $monthEnd, $monthStart, $monthEnd,
                (int) $editedAt->month, (int) $editedAt->year, ...$pairBindings,
            ]
        );
    }

    /**
     * Sub-monthly counterpart - see resetMonthly()'s own docblock for the
     * pair reasoning, identical here. No unit offset: the
     * unit system is refused on any period but monthly
     * (UnitTargetSystemChange::booted), so there is nothing to double-count
     * with.
     */
    private static function resetSubMonthly(array $pairs, Carbon $windowStart, Carbon $windowEnd, Carbon $editedAt): void
    {
        $today = Boundaries::today($editedAt);
        $start = $windowStart->format('Y-m-d H:i:s');
        $end = $windowEnd->format('Y-m-d H:i:s');
        $pairPlaceholders = implode(',', array_fill(0, count($pairs), '(?,?)'));
        $pairBindings = array_merge(...$pairs);

        DB::statement(
            'INSERT INTO target_ladder_diamond_offsets (user_id, agency_id, offset_date, diamonds, created_at, updated_at)'
            . ' SELECT g.receiver_id, COALESCE(g.agency_id, 0), ?,'
            . ' (SUM(g.giftPrice) - COALESCE(lo.total, 0)), NOW(), NOW()'
            . ' FROM gift_logs g'
            . ' LEFT JOIN ('
            . '   SELECT user_id, agency_id, SUM(diamonds) AS total FROM target_ladder_diamond_offsets'
            . '   WHERE offset_date BETWEEN ? AND ? GROUP BY user_id, agency_id'
            . ' ) lo ON lo.user_id = g.receiver_id AND lo.agency_id = COALESCE(g.agency_id, 0)'
            . " WHERE g.created_at BETWEEN ? AND ? AND COALESCE(g.agency_id, 0) != 0 AND (g.receiver_id, COALESCE(g.agency_id, 0)) IN ({$pairPlaceholders})"
            . ' GROUP BY g.receiver_id, COALESCE(g.agency_id, 0), lo.total'
            . ' HAVING SUM(g.giftPrice) > COALESCE(lo.total, 0)'
            . ' ON DUPLICATE KEY UPDATE diamonds = diamonds + VALUES(diamonds), updated_at = NOW()',
            [$today, $windowStart->format('Y-m-d'), $windowEnd->format('Y-m-d'), $start, $end, ...$pairBindings]
        );
    }
}
