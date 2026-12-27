<?php

namespace Modules\AgencyApp\Tests\Feature\Targets;

use Modules\AgencyApp\Entities\RemainingDiamond;
use App\Models\User;
use Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod;
use Modules\AgencyApp\Services\Earnings\HostEarningsService;
use Modules\AgencyApp\Services\Earnings\TargetEarningCloseLedger;
use Modules\AgencyApp\Support\TargetPeriod;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

/**
 * The remaining-diamonds carry (`remaining-diamonds`) must follow the target
 * period the agency runs on - daily, weekly, fifteen days or monthly - not the
 * calendar month.
 *
 * Measured on live clients, 2026-10-11 (read only): a fifteen_days client with remaining_diamonds=coins carried
 * 1,541,461 of 1,826,468 diamonds of its open September rows (one row per user: the command refused a second
 * conversion in the same calendar month). A weekly client with remaining_diamonds=diamonds: the synthetic gift_logs
 * row the carry writes had agency_id NULL, and the sub-monthly engine reads gift_logs by agency
 * (DiamondReadService::agencyWindowTotal), so that carry was invisible to it.
 *
 * Every case asks the engine's own reader (HostEarningsService::
 * rawReceivedForWindow) what the window AFTER the one that ended contains, so
 * the test cannot pass by writing a row the engine never counts.
 *
 * MONTHLY is the pinned baseline: it is correct today and must stay identical.
 */
class RemainingDiamondsRespectsTargetPeriodTest extends AgencyRegressionTestCase
{
    private int $agencyId;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['user_target_earnings', 'remaining_diamonds', 'monthly_diamond_receives', 'gift_logs', 'settings', 'agencies', 'target_earning_window_closes'] as $t) {
            if (! Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }

        $this->agencyId = $this->insertAgency();
    }

    private ?array $savedCalls = null;

    protected function tearDown(): void
    {
        if ($this->savedCalls !== null) {
            (new \ReflectionProperty(\App\Support\FeatureCalls::class, 'calls'))->setValue(null, $this->savedCalls);
        }
        Carbon::setTestNow();
        Cache::flush();

        parent::tearDown();
    }

    public static function everyPeriod(): array
    {
        return [
            'daily'        => [TargetPeriod::DAILY],
            'weekly'       => [TargetPeriod::WEEKLY],
            'fifteen_days' => [TargetPeriod::FIFTEEN_DAYS],
            'monthly'      => [TargetPeriod::MONTHLY],
        ];
    }

    public static function subMonthlyPeriods(): array
    {
        return [
            'daily'        => [TargetPeriod::DAILY],
            'weekly'       => [TargetPeriod::WEEKLY],
            'fifteen_days' => [TargetPeriod::FIFTEEN_DAYS],
        ];
    }

    private function setSetting(string $key, string $value): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => $key],
            ['value' => $value, 'created_at' => now(), 'updated_at' => now()]
        );
        \App\Helpers\Common::forgetSettingCaches($key);
    }

    private function configure(string $period, string $mode): void
    {
        $this->setSetting('timezone', 'UTC');
        $this->setSetting(AgencyTargetPeriod::SETTING_KEY, $period);
        $this->setSetting('remaining_diamonds_action', '1');
        $this->setSetting('remaining_diamonds', $mode);
        // the coins are priced by the wallet's user-diamond price since agencies 1.7.76 (wallet.diamond_quote): 1% as the admin sets it
        $this->setSetting('convert_pct_diamond', '100');
    }

    private function seedHost(): User
    {
        return $this->makeUser([
            'agency_id' => $this->agencyId,
            'type_user' => 1,
            'coin_balance' => 0,
        ]);
    }

    /** The window that contains $at on the configured period, as [start, end]. */
    private function windowAt(string $period, string $at): array
    {
        return TargetPeriod::bounds($period, Carbon::parse($at, 'UTC'));
    }

    /** An open row for a window that has ended: the shape the engine leaves behind. */
    private function openRow(User $host, string $period, Carbon $start, Carbon $end, int $remaining): void
    {
        DB::table('user_target_earnings')->insert([
            'user_id'           => $host->id,
            'user_agency_id'    => $this->agencyId,
            'month'             => (int) $start->month,
            'year'              => (int) $start->year,
            'period_type'       => $period,
            'period_start'      => $start->format('Y-m-d'),
            'period_end'        => $end->format('Y-m-d'),
            'remaining_diamond' => $remaining,
            'is_finished'       => 0,
            'created_at'        => $start,
            'updated_at'        => $start,
        ]);

        TargetEarningCloseLedger::markWindowClosed($period, $start->format('Y-m-d'), $end->format('Y-m-d'));
    }

    /** What the engine will count for the window that contains $at. */
    private function engineSees(User $host, string $period, Carbon $at): float
    {
        [$start, $end] = TargetPeriod::bounds($period, $at);

        return HostEarningsService::rawReceivedForWindow(
            $host->fresh(),
            $period,
            (int) $start->month,
            (int) $start->year,
            $start,
            $end,
            $this->agencyId
        );
    }

    private function runCarryAt(string $when): void
    {
        Carbon::setTestNow(Carbon::parse($when, 'UTC'));
        Cache::flush();
        Artisan::call('remaining-diamonds');
    }

    /**
     * 1. The carry reaches the engine, in the window AFTER the one that ended.
     *
     * @dataProvider everyPeriod
     */
    public function test_the_carried_diamonds_land_in_the_window_the_engine_scores_next(string $period): void
    {
        $this->configure($period, 'diamonds');
        $host = $this->seedHost();

        [$start, $end] = $this->windowAt($period, $period === TargetPeriod::MONTHLY ? '2026-09-15 12:00:00' : '2026-09-09 12:00:00');
        $this->openRow($host, $period, $start, $end, 500);

        $now = $end->copy()->addMinutes(5);
        $this->runCarryAt($now->toDateTimeString());

        $this->assertSame(
            500.0,
            $this->engineSees($host, $period, $now),
            "period={$period}: the 500 remaining diamonds of the window that just ended must show in the next window's raw total"
        );
    }

    /**
     * 2. Running the command again for the same window pays/carries nothing more.
     *
     * @dataProvider everyPeriod
     */
    public function test_a_second_run_for_the_same_window_carries_nothing_more(string $period): void
    {
        $this->configure($period, 'diamonds');
        $host = $this->seedHost();

        [$start, $end] = $this->windowAt($period, $period === TargetPeriod::MONTHLY ? '2026-09-15 12:00:00' : '2026-09-09 12:00:00');
        $this->openRow($host, $period, $start, $end, 500);

        $now = $end->copy()->addMinutes(5);
        $this->runCarryAt($now->toDateTimeString());
        $this->runCarryAt($now->copy()->addMinutes(10)->toDateTimeString());

        $this->assertSame(1, RemainingDiamond::where('user_id', $host->id)->count(), "period={$period}: one conversion per window");
        $this->assertSame(500.0, $this->engineSees($host, $period, $now), "period={$period}: carried once, not twice");
    }

    /**
     * 3. Two windows of the same calendar month both carry (diamonds mode).
     *
     * Today alreadyConverted() allows ONE conversion per user per calendar
     * month, so the second window's remainder is silently dropped.
     *
     * @dataProvider subMonthlyPeriods
     */
    public function test_two_windows_in_one_month_both_carry_in_diamonds_mode(string $period): void
    {
        $this->configure($period, 'diamonds');
        $host = $this->seedHost();

        [$s1, $e1] = $this->windowAt($period, '2026-09-02 12:00:00');
        $next      = $e1->copy()->addSecond();
        [$s2, $e2] = TargetPeriod::bounds($period, $next);

        $this->openRow($host, $period, $s1, $e1, 500);
        $this->openRow($host, $period, $s2, $e2, 300);

        $this->runCarryAt($e1->copy()->addMinutes(5)->toDateTimeString());
        $this->runCarryAt($e2->copy()->addMinutes(5)->toDateTimeString());

        $this->assertSame(2, RemainingDiamond::where('user_id', $host->id)->count(), "period={$period}: each ended window converts once");
        $this->assertSame(300.0, $this->engineSees($host, $period, $e2->copy()->addMinutes(5)), "period={$period}: the second window's 300 carries too");
    }

    /**
     * 4. the fifteen_days coins case: coins mode, two windows in one calendar month, both paid.
     *
     * @dataProvider subMonthlyPeriods
     */
    public function test_two_windows_in_one_month_both_pay_in_coins_mode(string $period): void
    {
        $this->configure($period, 'coins');
        $host = $this->seedHost();

        [$s1, $e1] = $this->windowAt($period, '2026-09-02 12:00:00');
        [$s2, $e2] = TargetPeriod::bounds($period, $e1->copy()->addSecond());

        $this->openRow($host, $period, $s1, $e1, 500);
        $this->openRow($host, $period, $s2, $e2, 300);

        $this->runCarryAt($e1->copy()->addMinutes(5)->toDateTimeString());
        $this->runCarryAt($e2->copy()->addMinutes(5)->toDateTimeString());

        // exchange_coin_percentage = 1  ->  floor(1% of 500) + floor(1% of 300) = 5 + 3
        $this->assertSame(8, (int) $host->fresh()->coin_balance, "period={$period}: both windows pay their remainder in coins");
    }

    /**
     * 5. Monthly is pinned: the September row is carried once, on the 1st, into
     * the October counter, with the agency on it - exactly what the command does today.
     */
    public function test_monthly_baseline_is_unchanged(): void
    {
        $this->configure(TargetPeriod::MONTHLY, 'diamonds');
        $host = $this->seedHost();

        [$start, $end] = $this->windowAt(TargetPeriod::MONTHLY, '2026-09-15 12:00:00');
        $this->openRow($host, TargetPeriod::MONTHLY, $start, $end, 500);

        $this->runCarryAt('2026-10-01 00:05:00');

        $row = DB::table('monthly_diamond_receives')
            ->where(['user_id' => $host->id, 'agency_id' => $this->agencyId, 'month' => 10, 'year' => 2026])
            ->first();

        $this->assertNotNull($row, 'the October counter of the host in his agency exists');
        $this->assertSame(500, (int) $row->monthly_diamond_received);
        $this->assertSame(1, RemainingDiamond::where('user_id', $host->id)->where('type', 'diamonds')->count());
    }

    private function process(string $method, User $host, int $diamonds, array $window): void
    {
        $cmd = new \Modules\AgencyApp\Console\RemainingDiamondUsersCommand();
        $m = new \ReflectionMethod($cmd, $method);
        $m->setAccessible(true);
        $dt = Carbon::parse('2026-09-10 00:05:00', 'UTC');
        // processCoins takes the wallet's price itself since agencies 1.7.76 (wallet.diamond_quote, faked in configure()): same arguments as processDiamonds
        $args = [$host, $diamonds, $dt, 9, 2026, $window];
        $m->invoke($cmd, ...$args);
    }

    /**
     * 6. The guard under the user lock and the UNIQUE index are what stop a second process whose
     * outer check was stale: calling the writer twice for one (user, window) pays once. Removing the
     * inner guard AND the index makes this pay twice (coin_balance = 10).
     */
    public function test_a_second_process_with_a_stale_outer_check_pays_once(): void
    {
        $this->configure(TargetPeriod::DAILY, 'coins');
        $host = $this->seedHost();
        $window = ['type' => 'daily', 'start' => '2026-09-09', 'carry_at' => Carbon::parse('2026-09-10 00:00:00', 'UTC')];

        $this->process('processCoins', $host, 500, $window);
        $this->process('processCoins', $host, 500, $window);

        $this->assertSame(5, (int) $host->fresh()->coin_balance);
        $this->assertSame(1, RemainingDiamond::where('user_id', $host->id)->count());
        $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $host->id)->count(), 'one ledger line per conversion');
    }

    /** 7. A window the close pass has not finished ('running') is not converted. */
    public function test_a_window_that_is_not_settled_yet_is_not_converted(): void
    {
        $this->configure(TargetPeriod::DAILY, 'coins');
        $host = $this->seedHost();
        [$start, $end] = $this->windowAt('daily', '2026-09-09 12:00:00');
        $this->openRow($host, 'daily', $start, $end, 500);
        DB::table('target_earning_window_closes')->where('period_type', 'daily')->where('window_start', $start->format('Y-m-d'))->update(['status' => 'running']);

        $this->runCarryAt('2026-09-10 00:05:00');

        $this->assertSame(0, (int) $host->fresh()->coin_balance);
        $this->assertSame(0, RemainingDiamond::where('user_id', $host->id)->count());
    }

    /** 8. The last second of a window converts nothing; the first second of the next one does. */
    public function test_the_boundary_second_decides(): void
    {
        $this->configure(TargetPeriod::DAILY, 'coins');
        $host = $this->seedHost();
        [$start, $end] = $this->windowAt('daily', '2026-09-09 12:00:00');
        $this->openRow($host, 'daily', $start, $end, 500);

        $this->runCarryAt('2026-09-09 23:59:59');
        $this->assertSame(0, (int) $host->fresh()->coin_balance, 'last second of the window: it has not closed');

        $this->runCarryAt('2026-09-10 00:00:00');
        $this->assertSame(5, (int) $host->fresh()->coin_balance, 'first second of the next window: converted');
    }

    /** 9. One coin-ledger line per conversion, and a re-run adds none. */
    public function test_one_ledger_line_per_conversion(): void
    {
        $this->configure(TargetPeriod::WEEKLY, 'coins');
        $host = $this->seedHost();
        [$start, $end] = $this->windowAt('weekly', '2026-09-09 12:00:00');
        $this->openRow($host, 'weekly', $start, $end, 500);

        $this->runCarryAt($end->copy()->addMinutes(5)->toDateTimeString());
        $this->runCarryAt($end->copy()->addMinutes(15)->toDateTimeString());

        $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $host->id)->count());
        $this->assertSame(5, (int) $host->fresh()->coin_balance);
    }

    /**
     * 10. The schedule: a monthly target runs the command monthly and NOT every ten minutes; any
     * other period runs it every ten minutes and NOT monthly. Removing a `when()` in Kernel makes
     * the command run twice a cycle.
     */
    public function test_the_schedule_follows_the_period(): void
    {
        $schedule = $this->app->make(\Illuminate\Console\Scheduling\Schedule::class);
        $events = collect($schedule->events())->filter(fn ($e) => str_contains((string) $e->command, 'remaining-diamonds'))->values();

        $this->assertCount(2, $events, 'one monthly entry and one every-ten-minutes entry');

        foreach ([TargetPeriod::MONTHLY => 'monthly', TargetPeriod::DAILY => 'every ten minutes', TargetPeriod::WEEKLY => 'every ten minutes', TargetPeriod::FIFTEEN_DAYS => 'every ten minutes'] as $period => $expectedRunner) {
            $this->setSetting(AgencyTargetPeriod::SETTING_KEY, $period);

            $running = $events->filter(fn ($e) => $e->filtersPass($this->app))->map(fn ($e) => $e->expression)->values()->all();

            $this->assertCount(1, $running, "period={$period}: exactly one schedule entry may run");
            $this->assertSame($expectedRunner === 'monthly' ? '0 0 1 * *' : '*/10 * * * *', $running[0], "period={$period}");
        }
    }


    /** 11. One host failing (its remaining_diamonds write throws) does not stop the next host of the window. */
    public function test_one_failing_host_does_not_stop_the_rest(): void
    {
        $this->configure(TargetPeriod::DAILY, 'coins');
        $bad = $this->seedHost();
        $good = $this->seedHost();
        [$start, $end] = $this->windowAt('daily', '2026-09-09 12:00:00');
        $this->openRow($bad, 'daily', $start, $end, 500);
        $this->openRow($good, 'daily', $start, $end, 700);

        RemainingDiamond::creating(function ($m) use ($bad) {
            if ((int) $m->user_id === (int) $bad->id) {
                throw new \RuntimeException('boom');
            }
        });

        try {
            $this->runCarryAt($end->copy()->addMinutes(5)->toDateTimeString());
        } finally {
            RemainingDiamond::flushEventListeners();
        }

        $this->assertSame(0, (int) $bad->fresh()->coin_balance, 'the failed host was rolled back entirely');
        $this->assertSame(0, RemainingDiamond::where('user_id', $bad->id)->count());
        $this->assertSame(7, (int) $good->fresh()->coin_balance, 'the next host is still converted');
    }
}
