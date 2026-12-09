<?php

namespace Modules\AgencyApp\Tests\Feature\Targets;

use Modules\AgencyApp\Entities\Agency;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#17 (owner-approved): the three agencies.target_usd
 * triggers on user_target used to sum ONLY the window containing today
 * (`CURDATE() BETWEEN period_start AND period_end`) - exactly one row under
 * the live monthly period, but under any shorter one every window that
 * already closed this month dropped out of the SUM the instant a new one
 * opened. Measured: 30 USD on day 1, 12 (not 42) on day 2.
 *
 * These tests drive the REAL trigger on the REAL migrated schema (no
 * RefreshDatabase/fake - the whole point is proving the SQL the migration
 * installs, not a PHP stand-in for it), inserting two windows that both fall
 * inside the CURRENT real calendar month regardless of which day the suite
 * actually runs on - the predicate only compares period_start/period_end
 * against the month's boundaries, never against today's exact date, which is
 * the entire fix.
 */
class AgencyTargetTriggerMonthlyWindowTest extends TestCase
{
    use DatabaseTransactions;

    private function makeAgency(): Agency
    {
        return Agency::create(['type' => 1, 'name' => 'QA #17 trigger', 'status' => 1]);
    }

    private function insertUserTargetRow(int $userId, int $agencyId, Carbon $day, float $agencyObtain): void
    {
        DB::table('user_target')->insert([
            'user_id' => $userId,
            'agency_id' => $agencyId,
            'add_month' => $day->month,
            'add_year' => $day->year,
            'period_type' => 'daily',
            'period_start' => $day->toDateString(),
            'period_end' => $day->toDateString(),
            'agency_obtain' => $agencyObtain,
            'user_obtain' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * THE test #17 asked for: two windows in the same month, same user,
     * different days - the sum must be the TOTAL of both, not just whichever
     * one happens to contain today.
     */
    public function test_two_windows_in_the_same_month_for_the_same_user_sum_together(): void
    {
        $agency = $this->makeAgency();
        $userId = 900_001;

        $monthStart = Carbon::now()->startOfMonth();
        $dayOne = $monthStart->copy();
        // Every Gregorian month has at least 28 days, so +1 day never leaves it.
        $dayTwo = $monthStart->copy()->addDay();

        $this->insertUserTargetRow($userId, $agency->id, $dayOne, 30.0);
        $this->assertSame(30.0, (float) $agency->fresh()->target_usd, 'precondition: the first window alone.');

        $this->insertUserTargetRow($userId, $agency->id, $dayTwo, 12.0);

        $this->assertSame(
            42.0,
            (float) $agency->fresh()->target_usd,
            'THE FIX voice-room/meow-live-backend#17: two windows in the same calendar month must sum '
            . 'together (30 + 12 = 42), not reset to only the newest one (12).'
        );
    }

    /**
     * A row whose window belongs to an EARLIER month must never count toward
     * the current month's figure - the fix widens the SUM to "this calendar
     * month", not "every row that ever existed".
     */
    public function test_a_row_from_last_month_does_not_count(): void
    {
        $agency = $this->makeAgency();
        $userId = 900_002;

        $lastMonthDay = Carbon::now()->startOfMonth()->subDay();

        // Deliberately NOT today's exact date: on the old `CURDATE() BETWEEN
        // period_start AND period_end` predicate, a window that is not today
        // was excluded too (the exact bug this migration fixes), so pinning
        // this to "today" would make the second assertion pass under the old
        // trigger by coincidence whenever the suite happens to run on the
        // 1st of the month.
        $thisMonthDay = Carbon::now()->startOfMonth();
        if ($thisMonthDay->isSameDay(Carbon::now())) {
            $thisMonthDay = $thisMonthDay->copy()->addDay();
        }

        $this->insertUserTargetRow($userId, $agency->id, $lastMonthDay, 500.0);

        $this->assertSame(
            0.0,
            (float) $agency->fresh()->target_usd,
            "a window dated last month must not be summed into this month's target_usd."
        );

        $this->insertUserTargetRow($userId, $agency->id, $thisMonthDay, 10.0);

        $this->assertSame(
            10.0,
            (float) $agency->fresh()->target_usd,
            'only the current-month row counts once one exists - last month\'s 500 must still be excluded.'
        );
    }
}
