<?php

namespace Modules\AgencyApp\Tests\Feature\Targets;

use Modules\AgencyApp\Entities\Agency;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#395 (found by Mariam's review of #17): #17's
 * predicate - `period_start >= <this month start> AND period_end <= <this
 * month end>` - requires the WHOLE window to fit inside one calendar month.
 * A window that opens in one month and closes in the next (a weekly period
 * straddling a month boundary) fails BOTH halves of that AND: it is not
 * `period_end <= <this month's end>` in the month it opened in, and not
 * `period_start >= <this month's start>` in the month it closes in. The row
 * vanished from BOTH months' sums instead of counting in either.
 *
 * 2026_10_01_090000 fixes this by dropping the `period_end` bound entirely -
 * a row is attributed to whichever month its `period_start` falls in,
 * regardless of where `period_end` lands.
 *
 * Real trigger on the real migrated schema, same contract as
 * AgencyTargetTriggerMonthlyWindowTest (#17's own tests) - no RefreshDatabase
 * or fake SQL.
 */
class AgencyTargetTriggerCrossMonthWindowTest extends TestCase
{
    use DatabaseTransactions;

    private function makeAgency(): Agency
    {
        return Agency::create(['type' => 1, 'name' => 'QA #395 trigger', 'status' => 1]);
    }

    private function insertUserTargetRow(int $userId, int $agencyId, Carbon $periodStart, Carbon $periodEnd, float $agencyObtain): void
    {
        DB::table('user_target')->insert([
            'user_id' => $userId,
            'agency_id' => $agencyId,
            'add_month' => $periodStart->month,
            'add_year' => $periodStart->year,
            'period_type' => 'weekly',
            'period_start' => $periodStart->toDateString(),
            'period_end' => $periodEnd->toDateString(),
            'agency_obtain' => $agencyObtain,
            'user_obtain' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * THE test #395 asked for: a window whose period_start is in the current
     * calendar month but whose period_end spills into next month - it must
     * count in THIS month's sum (attributed by period_start), not vanish.
     */
    public function test_a_window_crossing_into_next_month_counts_in_the_period_start_month(): void
    {
        $agency = $this->makeAgency();
        $userId = 900_101;

        $monthEnd = Carbon::now()->endOfMonth()->startOfDay();
        // Opens on the last day of this month, closes on the first of next -
        // period_start is unambiguously THIS month, period_end unambiguously
        // next month.
        $periodStart = $monthEnd->copy();
        $periodEnd = $monthEnd->copy()->addDay();

        $this->insertUserTargetRow($userId, $agency->id, $periodStart, $periodEnd, 75.0);

        $this->assertSame(
            75.0,
            (float) $agency->fresh()->target_usd,
            'THE FIX voice-room/meow-live-backend#395: a window opening this month and closing next '
            . 'month must still count in this month\'s sum, attributed by period_start.'
        );
    }

    /**
     * The mirror: a window that opened LAST month and closes THIS month must
     * NOT count in this month's sum - it was already attributed to last
     * month by its own period_start, and double-counting it here would be
     * the opposite failure.
     */
    public function test_a_window_that_opened_last_month_and_closes_this_month_does_not_count_this_month(): void
    {
        $agency = $this->makeAgency();
        $userId = 900_102;

        $monthStart = Carbon::now()->startOfMonth();
        // Opened on the last day of last month, closes on the first of this
        // one - period_start is unambiguously last month.
        $periodStart = $monthStart->copy()->subDay();
        $periodEnd = $monthStart->copy();

        $this->insertUserTargetRow($userId, $agency->id, $periodStart, $periodEnd, 999.0);

        $this->assertSame(
            0.0,
            (float) $agency->fresh()->target_usd,
            "a window whose period_start belongs to LAST month must not count toward THIS month's sum, "
            . 'even though its period_end falls inside this month - that would double-count it against '
            . "last month's own attribution of the same row."
        );
    }

    /**
     * A cross-month window and an ordinary same-month window for the same
     * agency must sum together, exactly like #17's own same-month case.
     */
    public function test_a_cross_month_window_sums_with_an_ordinary_window_in_the_same_month(): void
    {
        $agency = $this->makeAgency();
        $userId = 900_103;

        $monthEnd = Carbon::now()->endOfMonth()->startOfDay();
        $this->insertUserTargetRow($userId, $agency->id, $monthEnd->copy(), $monthEnd->copy()->addDay(), 75.0);

        $monthStart = Carbon::now()->startOfMonth();
        $this->insertUserTargetRow($userId + 1, $agency->id, $monthStart, $monthStart->copy(), 25.0);

        $this->assertSame(
            100.0,
            (float) $agency->fresh()->target_usd,
            'a cross-month window (75) and an ordinary same-month window (25) must sum to 100.'
        );
    }
}
