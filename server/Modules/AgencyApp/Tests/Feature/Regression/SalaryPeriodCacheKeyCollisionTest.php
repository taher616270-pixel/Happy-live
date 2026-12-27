<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\AgencyApp\Console\UpdateUserSalaries;
use App\Helpers\Common;
use Modules\AgencyApp\Entities\MonthlyDiamondReceive;
use App\Models\User;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Carbon\Carbon;
use Illuminate\Console\OutputStyle;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * UserEarningsTrait::calculateUserSalary() throttles per host with
 * Cache::add($key, true, 30s). The key used to be 'cache-data-mystore-{id}' —
 * the host, and nothing about WHICH month is being calculated.
 *
 * At 00:00 on the 1st two schedulers hit the same hosts at once:
 *   - users:reset-monthly-diamond (Kernel.php:37) closes the PREVIOUS month,
 *     calling calculateUserSalary(month: prev, year: prev)
 *     (ResetUserMonthlyDiamond.php:52)
 *   - users:update-salaries (Kernel.php:114, every ten minutes) opens the
 *     CURRENT one, calling calculateUserSalary() with no arguments
 *
 * One key for two periods: whichever landed first claimed the host, and the
 * other became a silent no-op for it — that host either never got last month
 * closed or never got this month opened. No exception, no log, no counter.
 *
 * The key now carries year and month, so the two periods no longer collide
 * while a run of the SAME period still deduplicates itself.
 *
 * The second half of this file covers the other silence in the same method: a
 * host whose calculation threw produced `$this->error("Failed user ID N")` and
 * nothing else — the caught \Throwable was never inspected, so a host could
 * fail every ten minutes for months with no message, no class, no stack.
 */
class SalaryPeriodCacheKeyCollisionTest extends AgencyRegressionTestCase
{
    private const PREVIOUS_MONTH = 8;

    private const CURRENT_MONTH = 9;

    private const YEAR = 2026;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['user_target_earnings', 'monthly_diamond_receives', 'users_joined_agencies'] as $table) {
            if (!Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in meow_qa_test.");
            }
        }

        // calculateUserSalary() sweeps every host in the schema. Park the ones
        // this test did not create so the assertions describe our own fixture
        // and the sweep stays small; DatabaseTransactions rolls this back.
        User::query()->where('target_earning_needs_update', 1)->update(['target_earning_needs_update' => 0]);

        // The trait skips all work unless this cache entry is truthy. Stored
        // without a TTL because the tests that freeze the clock move it past
        // any expiry the file store would have written here.
        Cache::forever('host_agency', true);

        // RegularTarget::resolveWeights() refuses to price ANY host at all
        // once diamonds+hours+days stops summing to 100
        // (TargetEarningDistributionRatioMisconfigured) - a guard this same class of
        // fixture already needed fixing twice elsewhere (same bug, this file
        // just missed it). This suite never seeds these settings itself, so
        // every calculateUserSalary() call in it threw that exception and
        // every assertion below was checking the state left behind by a
        // caught, per-host failure - not the period-cache-key fix this file
        // exists to guard. diamonds=100/hours=0/days=0 prices entirely on
        // diamonds, matching every fixture's use of monthly_diamond_receives
        // as the only signal; TargetDiamondsRateService::KEY (agency_target_diamonds_per_usd)
        // is the conversion HostEarningsService needs to turn diamonds into
        // dollars at all.
        foreach (['diamonds' => '100', 'hours' => '0', 'days' => '0'] as $key => $value) {
            DB::table('settings')->where('key', $key)->delete();
            DB::table('settings')->insert(['key' => $key, 'value' => $value]);
            Cache::forget($key);
        }
        DB::table('settings')->where('key', \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY)->delete();
        DB::table('settings')->insert(['key' => \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY, 'value' => '1000']);
        Cache::forget(\Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Cache::flush();
        parent::tearDown();
    }

    /**
     * Both schedulers reach calculateUserSalary() through a Command, which is
     * what supplies $this->error(). Use the real one rather than a stand-in so
     * the trait is exercised exactly as production wires it.
     */
    private function salaryCommand(): UpdateUserSalaries
    {
        $command = new UpdateUserSalaries();
        $command->setLaravel($this->app);
        $command->setOutput(new OutputStyle(new ArrayInput([]), new BufferedOutput()));

        return $command;
    }

    private function makeHost(int $agencyId): User
    {
        $host = $this->makeUser([
            'agency_id'         => $agencyId,
            'type_user'         => 1,
            'target_earning_needs_update' => 1,
        ]);

        UsersJoinedAgency::create([
            'agency_id' => $agencyId,
            'user_id'   => $host->id,
            'type'      => UsersJoinedAgency::JOINED_AS_MEMBER,
            'join_date' => Carbon::create(self::YEAR, 1, 1, 0, 0, 0, 'UTC'),
        ]);

        return $host;
    }

    private function recordDiamonds(User $host, int $agencyId, int $month, int $amount): void
    {
        MonthlyDiamondReceive::create([
            'user_id'                  => $host->id,
            'agency_id'                => $agencyId,
            'month'                    => $month,
            'year'                     => self::YEAR,
            'monthly_diamond_received' => $amount,
        ]);
    }

    private function salaryRow(User $host, int $month): ?UserTargetEarning
    {
        return UserTargetEarning::where('user_id', $host->id)
            ->where('month', $month)
            ->where('year', self::YEAR)
            ->first();
    }

    /**
     * The month-boundary collision itself: the monthly close-out runs first for
     * August, then the ten-minute job runs for September against the same host.
     * Both periods must land.
     *
     * target_earning_needs_update is set back to 1 between the two calls because the
     * first pass clears it (HostEarningsService::calculateTarget) — in
     * production the two commands read the flag before either had cleared it,
     * and live gift traffic sets it straight back anyway. Isolating that flag
     * leaves the cache key as the only thing that can suppress the second run.
     */
    public function test_closing_the_previous_month_does_not_suppress_the_current_one(): void
    {
        $agencyId = $this->insertAgency();
        $host     = $this->makeHost($agencyId);

        $this->recordDiamonds($host, $agencyId, self::PREVIOUS_MONTH, 120_000);
        $this->recordDiamonds($host, $agencyId, self::CURRENT_MONTH, 45_000);

        $command = $this->salaryCommand();

        $command->calculateUserSalary(month: self::PREVIOUS_MONTH, year: self::YEAR);

        User::whereKey($host->id)->update(['target_earning_needs_update' => 1]);

        $command->calculateUserSalary(month: self::CURRENT_MONTH, year: self::YEAR);

        $closed = $this->salaryRow($host, self::PREVIOUS_MONTH);
        $opened = $this->salaryRow($host, self::CURRENT_MONTH);

        $this->assertNotNull($closed, 'August must be calculated.');
        $this->assertNotNull(
            $opened,
            'September was silently skipped: the period-blind cache key from the August run '
            . 'was still live, so Cache::add() refused and this host lost a whole month.'
        );

        $this->assertSame(120_000, (int) $closed->achieved_diamond, 'August must carry August diamonds.');
        $this->assertSame(45_000, (int) $opened->achieved_diamond, 'September must carry September diamonds.');
        $this->assertSame($agencyId, (int) $closed->user_agency_id);
        $this->assertSame($agencyId, (int) $opened->user_agency_id);
    }

    /**
     * The opposite scheduling order — the ten-minute job wins the race and the
     * monthly close-out arrives second. The month that gets dropped flips, so
     * both directions have to be guarded.
     */
    public function test_opening_the_current_month_does_not_suppress_the_previous_close_out(): void
    {
        $agencyId = $this->insertAgency();
        $host     = $this->makeHost($agencyId);

        $this->recordDiamonds($host, $agencyId, self::PREVIOUS_MONTH, 300_000);
        $this->recordDiamonds($host, $agencyId, self::CURRENT_MONTH, 10_000);

        $command = $this->salaryCommand();

        $command->calculateUserSalary(month: self::CURRENT_MONTH, year: self::YEAR);

        User::whereKey($host->id)->update(['target_earning_needs_update' => 1]);

        $command->calculateUserSalary(month: self::PREVIOUS_MONTH, year: self::YEAR);

        $this->assertNotNull($this->salaryRow($host, self::CURRENT_MONTH), 'September must be calculated.');
        $this->assertNotNull(
            $this->salaryRow($host, self::PREVIOUS_MONTH),
            'The August close-out was silently skipped by the September run\'s cache key — '
            . 'this host would never have had last month settled.'
        );

        $this->assertSame(300_000, (int) $this->salaryRow($host, self::PREVIOUS_MONTH)->achieved_diamond);
        $this->assertSame(10_000, (int) $this->salaryRow($host, self::CURRENT_MONTH)->achieved_diamond);
    }

    /**
     * The same year/month in two different years must not share a bucket
     * either — a January close-out spans the year boundary.
     */
    public function test_the_same_month_in_two_different_years_does_not_collide(): void
    {
        $agencyId = $this->insertAgency();
        $host     = $this->makeHost($agencyId);

        MonthlyDiamondReceive::create([
            'user_id'                  => $host->id,
            'agency_id'                => $agencyId,
            'month'                    => 12,
            'year'                     => self::YEAR - 1,
            'monthly_diamond_received' => 88_000,
        ]);
        MonthlyDiamondReceive::create([
            'user_id'                  => $host->id,
            'agency_id'                => $agencyId,
            'month'                    => 12,
            'year'                     => self::YEAR,
            'monthly_diamond_received' => 22_000,
        ]);

        $command = $this->salaryCommand();

        $command->calculateUserSalary(month: 12, year: self::YEAR - 1);
        User::whereKey($host->id)->update(['target_earning_needs_update' => 1]);
        $command->calculateUserSalary(month: 12, year: self::YEAR);

        $lastYear = UserTargetEarning::where('user_id', $host->id)->where('month', 12)->where('year', self::YEAR - 1)->first();
        $thisYear = UserTargetEarning::where('user_id', $host->id)->where('month', 12)->where('year', self::YEAR)->first();

        $this->assertNotNull($lastYear, 'December of the previous year must be calculated.');
        $this->assertNotNull($thisYear, 'December of this year must not be swallowed by the previous year\'s key.');

        $this->assertSame(88_000, (int) $lastYear->achieved_diamond);
        $this->assertSame(22_000, (int) $thisYear->achieved_diamond);
    }

    /**
     * The throttle is still a throttle: a second pass over the SAME period
     * inside the 30 second window must remain a no-op, so two overlapping
     * users:update-salaries runs cannot recalculate one host twice.
     */
    public function test_a_repeat_run_of_the_same_period_is_still_throttled(): void
    {
        $agencyId = $this->insertAgency();
        $host     = $this->makeHost($agencyId);

        $this->recordDiamonds($host, $agencyId, self::CURRENT_MONTH, 70_000);

        $command = $this->salaryCommand();
        $command->calculateUserSalary(month: self::CURRENT_MONTH, year: self::YEAR);

        $firstPass = $this->salaryRow($host, self::CURRENT_MONTH);
        $this->assertNotNull($firstPass);

        // Move the recorded total, re-arm the flag, and run the same period
        // again. The throttle must hold, so the stored row keeps the old value.
        MonthlyDiamondReceive::where('user_id', $host->id)
            ->where('month', self::CURRENT_MONTH)
            ->where('year', self::YEAR)
            ->update(['monthly_diamond_received' => 999_000]);
        User::whereKey($host->id)->update(['target_earning_needs_update' => 1]);

        $command->calculateUserSalary(month: self::CURRENT_MONTH, year: self::YEAR);

        $this->assertSame(
            70_000,
            (int) $this->salaryRow($host, self::CURRENT_MONTH)->achieved_diamond,
            'Within the 30s window the same period must still be skipped — the fix scopes the throttle, it does not remove it.'
        );
    }

    /**
     * A null month/year means "the current period in the panel timezone",
     * which is exactly how ResetUserMonthlyDiamond calls it on any day but the
     * 1st and how UpdateUserSalaries calls it always. It must therefore share
     * a bucket with the explicit current period rather than open a second one.
     */
    public function test_null_arguments_resolve_to_the_current_period_and_share_its_bucket(): void
    {
        Carbon::setTestNow(Carbon::create(self::YEAR, self::CURRENT_MONTH, 15, 12, 0, 0, 'UTC'));

        $agencyId = $this->insertAgency();
        $host     = $this->makeHost($agencyId);

        $this->recordDiamonds($host, $agencyId, self::CURRENT_MONTH, 55_000);

        $command = $this->salaryCommand();
        $command->calculateUserSalary();

        $row = $this->salaryRow($host, self::CURRENT_MONTH);
        $this->assertNotNull($row, 'A null-argument run must calculate the current period.');
        $this->assertSame(55_000, (int) $row->achieved_diamond);

        MonthlyDiamondReceive::where('user_id', $host->id)->update(['monthly_diamond_received' => 999_000]);
        User::whereKey($host->id)->update(['target_earning_needs_update' => 1]);

        $command->calculateUserSalary(month: self::CURRENT_MONTH, year: self::YEAR);

        $this->assertSame(
            55_000,
            (int) $this->salaryRow($host, self::CURRENT_MONTH)->achieved_diamond,
            'The explicit current period must reuse the null run\'s bucket, not double-calculate the host.'
        );
    }

    /**
     * A host whose salary calculation throws must leave a usable trace.
     *
     * The failure staged here is a real one: monthly_diamond_receives
     * .monthly_diamond_received is a SIGNED bigint while
     * user_target_earnings.achieved_diamond / .remaining_diamond are UNSIGNED, so a
     * negative running total (a clawback or a correction that overshot) makes
     * the salary write fail with MySQL 1264 under STRICT_TRANS_TABLES. That
     * host's salary then silently dies on every single run — which is exactly
     * the class of fault the old handler erased.
     */
    public function test_a_failing_host_is_logged_with_the_exception_and_the_period(): void
    {
        $agencyId = $this->insertAgency();
        $host     = $this->makeHost($agencyId);

        $this->recordDiamonds($host, $agencyId, self::CURRENT_MONTH, -1);

        Log::spy();

        $this->salaryCommand()->calculateUserSalary(month: self::CURRENT_MONTH, year: self::YEAR);

        $this->assertNull(
            $this->salaryRow($host, self::CURRENT_MONTH),
            'Sanity check: this fixture is meant to make the salary write fail.'
        );

        Log::shouldHaveReceived('error')
            ->withArgs(function ($message, $context = []) use ($host) {
                return $message === 'calculateUserSalary failed for a host'
                    && ($context['user_id'] ?? null) === $host->id
                    && ($context['month'] ?? null) === self::CURRENT_MONTH
                    && ($context['year'] ?? null) === self::YEAR
                    && ($context['exception'] ?? null) instanceof \Throwable;
            })
            ->once();
    }

    /**
     * The whole sweep must survive one bad host: the next host in the same
     * chunk still gets calculated.
     */
    public function test_one_failing_host_does_not_abort_the_sweep(): void
    {
        $agencyId = $this->insertAgency();

        $doomed  = $this->makeHost($agencyId);
        $healthy = $this->makeHost($agencyId);

        $this->recordDiamonds($doomed, $agencyId, self::CURRENT_MONTH, -1);
        $this->recordDiamonds($healthy, $agencyId, self::CURRENT_MONTH, 33_000);

        $this->salaryCommand()->calculateUserSalary(month: self::CURRENT_MONTH, year: self::YEAR);

        $this->assertNull($this->salaryRow($doomed, self::CURRENT_MONTH));
        $this->assertSame(
            33_000,
            (int) $this->salaryRow($healthy, self::CURRENT_MONTH)?->achieved_diamond,
            'A host that throws must not take the rest of the chunk down with it.'
        );
    }

    /**
     * Locks the fix in place at the level it lives: two periods, two buckets.
     */
    public function test_the_throttle_key_is_scoped_to_the_period(): void
    {
        $agencyId = $this->insertAgency();
        $host     = $this->makeHost($agencyId);

        $this->recordDiamonds($host, $agencyId, self::PREVIOUS_MONTH, 1_000);
        $this->recordDiamonds($host, $agencyId, self::CURRENT_MONTH, 2_000);

        $command = $this->salaryCommand();
        $command->calculateUserSalary(month: self::PREVIOUS_MONTH, year: self::YEAR);

        $this->assertTrue(
            Cache::has('cache-data-mystore-' . $host->id . '-' . self::YEAR . '-' . self::PREVIOUS_MONTH),
            'The August run must claim the August bucket.'
        );
        $this->assertFalse(
            Cache::has('cache-data-mystore-' . $host->id . '-' . self::YEAR . '-' . self::CURRENT_MONTH),
            'The August run must leave September free to claim.'
        );
        $this->assertFalse(
            Cache::has('cache-data-mystore-' . $host->id),
            'The period-blind key must be gone; it is what blocked the second month.'
        );

        // Nothing about the surrounding money path changed.
        $this->assertSame(
            0,
            (int) DB::table('user_target_earnings')
                ->where('user_id', $host->id)
                ->where('year', self::YEAR)
                ->where('month', self::CURRENT_MONTH)
                ->count()
        );
    }
}
