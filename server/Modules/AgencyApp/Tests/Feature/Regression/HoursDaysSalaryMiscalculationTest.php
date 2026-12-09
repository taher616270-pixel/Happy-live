<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * hours_days is the "did this host stream enough hours today for the day to
 * count" threshold. It is read raw as `Cache::get('hours_days') ?? 2` in five
 * places feeding the host's monthly valid-day count, and through it, salary
 * / target eligibility:
 *
 *     app/Classes/UserHandling.php:49          (sets users.today_days)
 *     app/Models/User.php:353                  (getTotalDays)
 *     app/Models/User.php:384                  (getTotalDaysJoinedAgency)
 *     app/Models/User.php:408                  (getTotalDaysJoinedAgencyByMonth)
 *     Modules/AgencyApp/Services/Domain/AgencyService.php:850   (getSalaryInfoByMonth daily report)
 *
 * Unlike host_agency — which AppServiceProvider::setupAppSettings() re-puts
 * into the cache on every request (see CacheGateHasPermanentSourceTest) —
 * nothing repopulates the 'hours_days' cache key at boot. The only thing
 * that ever primes it is Common::getSettingValue('hours_days'), fired as a
 * side effect when an admin opens the Agency Settings page (it happens to
 * cache under the same literal key). Until that happens — i.e. after every
 * cache flush, queue/worker restart, or on a fresh install that has never
 * had that page opened — the five reads above are NULL and silently fall
 * back to the hard-coded default of 2 hours, no matter what
 * settings.hours_days actually holds.
 *
 * Two clients both run settings.hours_days = '1'. This test reproduces
 * that exact configuration: a host who streamed 1.5h in one calendar day
 * (which clears their owner-configured 1h threshold, so the day must count)
 * has that day silently dropped by getTotalDaysJoinedAgency() — used by
 * AgencyService::getSalaryInfoByMonth() to build the active_days figure the
 * host sees and that feeds target/salary eligibility — because the code
 * demands 2h instead.
 *
 * Live settings rows read across all four client servers plus the demo
 * (2026-09-02):
 *
 *     Client A   hours_days=1
 *     Client B   hours_days=1  AND  hours=0
 *     Client C   hours_days absent           hours=0
 *     Client D   hours_days absent           hours absent
 *     Demo   hours_days=2
 *
 * `hours` (no `_days`) is NOT the same setting under a second name. It is the
 * salary-distribution weight for the "cleared the Target's hours sub-goal"
 * bucket, read via Common::getSettingsValue('hours') in
 * Modules\AgencyApp\Services\Earnings\RegularTarget.php:28,64 and compared against
 * Target::hours (a per-tier column) — a completely different formula with no
 * shared read or write path with hours_days. getSettingsValue() also
 * Cache::forget()s before every rememberForever(), so unlike hours_days it
 * already re-reads settings.hours on every call and carries no cache-gate
 * defect of its own. Client B's hours=0 simply means 0% of that bucket's weight
 * is configured there — it does not interact with hours_days in any way;
 * test_single_client_combo_hours_days_and_unrelated_hours_percentage_do_not_collide
 * proves the two settings coexisting with real, divergent values changes
 * nothing about the hours_days calculation.
 *
 * So only three distinct hours_days states exist across all five
 * deployments — '1' (clients A and B), absent (C and D), '2' (demo) — and all
 * three are exercised below.
 */
class HoursDaysSalaryMiscalculationTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['live_times', 'settings'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in meow_qa_a.");
            }
        }
    }

    private function setHoursDaysSetting(?string $value): void
    {
        DB::table('settings')->where('key', 'hours_days')->delete();

        if ($value !== null) {
            DB::table('settings')->insert([
                'key' => 'hours_days',
                'value' => $value,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function logOneDayOfHours(User $host, float $hours): void
    {
        DB::table('live_times')->insert([
            'uid' => $host->id,
            'start_time' => now()->subHours($hours)->timestamp,
            'end_time' => (string) now()->timestamp,
            'hours' => $hours,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** The unrelated salary-distribution weight setting — same table, different key. */
    private function setUnrelatedHoursPercentageSetting(string $value): void
    {
        DB::table('settings')->where('key', 'hours')->delete();

        DB::table('settings')->insert([
            'key' => 'hours',
            'value' => $value,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Clients A and B's real configuration: the owner set the threshold to 1 hour.
     * A host who streamed 1.5h that day cleared it and the day must count.
     *
     * FAILS on the current code: Cache::get('hours_days') is NULL (nothing
     * populated it — Cache::flush() in RegressionTestCase::setUp() mirrors a fresh
     * worker/cache flush, not a warmed-up admin session), so all five raw
     * reads fall back to the hard-coded 2h default and 1.5h < 2h drops the
     * day, returning 0 instead of 1.
     */
    public function test_hours_days_configured_as_one_credits_the_day_the_host_actually_cleared(): void
    {
        $this->setHoursDaysSetting('1');
        $host = $this->makeUser();
        $this->logOneDayOfHours($host, 1.5);

        $this->assertNull(
            Cache::get('hours_days'),
            'Sanity check: nothing has populated the raw cache key yet — this reproduces a fresh '
            . 'worker/cache flush, not a warmed-up admin session.'
        );

        $totalDays = $host->getTotalDaysJoinedAgency();

        $this->assertSame(
            1,
            $totalDays,
            'Host streamed 1.5h against the owner-configured 1h threshold (settings.hours_days=1, '
            . "clients A and B's real value) — the day must count. Got {$totalDays}: the raw "
            . "Cache::get('hours_days') read silently fell back to the hard-coded 2h default and "
            . 'dropped a day the host actually earned, which feeds active_days / salary eligibility.'
        );
    }

    /**
     * Control: the owner configured the SAME value as the hard-coded
     * fallback (the demo's real settings.hours_days = '2'). The bug is
     * invisible here — this passes before AND after the fix, which is
     * exactly why the demo never showed it.
     */
    public function test_hours_days_configured_as_two_matches_the_fallback_bug_is_invisible_here(): void
    {
        $this->setHoursDaysSetting('2');
        $host = $this->makeUser();
        $this->logOneDayOfHours($host, 1.5);

        $totalDays = $host->getTotalDaysJoinedAgency();

        $this->assertSame(0, $totalDays, '1.5h does not clear a 2h threshold; the day must not count.');
    }

    /**
     * Control: no settings.hours_days row at all (a fresh install that has
     * never had the Agency Settings page opened — clients C and D's real
     * state). There is no configured value to disagree with, so the
     * hard-coded 2h default IS the correct behaviour here, before and after
     * the fix.
     */
    public function test_hours_days_row_absent_falls_back_to_the_documented_default(): void
    {
        $this->setHoursDaysSetting(null);
        $host = $this->makeUser();
        $this->logOneDayOfHours($host, 1.5);

        $totalDays = $host->getTotalDaysJoinedAgency();

        $this->assertSame(0, $totalDays, '1.5h does not clear the documented 2h default; the day must not count.');
    }

    /**
     * Client B's exact real combination: settings.hours_days='1' AND the
     * unrelated settings.hours='0' both present at once. Proves the two
     * differently-named settings do not collide or shadow one another —
     * hours_days still reads its own row and credits the day, unaffected by
     * hours=0 sitting in the same table.
     */
    public function test_single_client_combo_hours_days_and_unrelated_hours_percentage_do_not_collide(): void
    {
        $this->setHoursDaysSetting('1');
        $this->setUnrelatedHoursPercentageSetting('0');
        $host = $this->makeUser();
        $this->logOneDayOfHours($host, 1.5);

        $totalDays = $host->getTotalDaysJoinedAgency();

        $this->assertSame(
            1,
            $totalDays,
            "Client B's real settings rows (hours_days=1, hours=0) coexist. The day must still count "
            . "exactly as it does with hours_days=1 alone — got {$totalDays}. If this ever drops to 0, "
            . "something started reading the unrelated 'hours' salary-distribution-weight key as if it "
            . "were the daily-activity threshold."
        );
    }
}
