<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use App\Support\Boundaries;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod;
use Modules\AgencyApp\Support\TargetPeriod;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\HostLevel\Entities\HostLevelWinner;

/**
 * The one timeline of the owner's rule (SPEC-cutover-timeline-1203): a server whose week was Saturday to Friday, deployed on Thursday 2026-12-03.
 * The upgrade writes `week_cutover` = old 11-28 .. 12-04, first new week 12-05 .. 12-12 (8 days); the week open at the deploy closes as it always would
 * and is paid once, the first new week is paid once, then the Sunday weeks. Every day from 11-21 to 12-19 is in ONE period: no day paid twice, none lost.
 * The target (and so the salaries it closes) and the host level read it.
 */
class SaturdayServerDeployedThursdayTargetTimelineTest extends AgencyRegressionTestCase
{
    /** the periods of the timeline, first day and last day (the day before the open week is the one that was paid, or is paid, under the old schedule) */
    private const PERIODS = [
        ['2026-11-21', '2026-11-27'],
        ['2026-11-28', '2026-12-04'],   // the week open at the deploy: closes on its old edge, paid once
        ['2026-12-05', '2026-12-12'],   // the first new week: 8 days, paid once
        ['2026-12-13', '2026-12-19'],   // then the Sunday weeks
    ];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['settings', 'target_earning_window_closes'] as $t) {
            if (! Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing.");
            }
        }
        DB::table('settings')->whereIn('key', [Boundaries::CUTOVER_KEY, AgencyTargetPeriod::SETTING_KEY])->delete();
        DB::table('target_earning_window_closes')->where('period_type', TargetPeriod::WEEKLY)->delete();
        $this->setting(AgencyTargetPeriod::SETTING_KEY, TargetPeriod::WEEKLY);
        $this->setting(Boundaries::CUTOVER_KEY, json_encode(Boundaries::planCutover(Carbon::parse('2026-12-03 10:00:00', 'UTC'), Carbon::SATURDAY)));
        Boundaries::flush();
        TargetPeriod::forgetSettled();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Cache::flush();
        Boundaries::flush();

        parent::tearDown();
    }

    private function setting(string $key, string $value): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        Cache::forget($key);
        \App\Helpers\Common::forgetSettingCaches($key);
    }

    /** @return array{0: string, 1: string} */
    private function target(string $at): array
    {
        [$from, $to] = TargetPeriod::bounds(TargetPeriod::WEEKLY, Carbon::parse($at, 'UTC'));

        return [$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s')];
    }

    /** @return list<string> the window starts of the weekly rows of the ledger */
    private function ledgerStarts(): array
    {
        return DB::table('target_earning_window_closes')->where('period_type', TargetPeriod::WEEKLY)->orderBy('window_start')->pluck('window_start')->map(fn ($d) => substr((string) $d, 0, 10))->all();
    }

    public function test_every_day_from_11_21_to_12_19_is_in_exactly_one_period_with_no_gap_and_no_overlap(): void
    {
        $windows = [];
        for ($day = Carbon::parse('2026-11-21', 'UTC'); $day->lte(Carbon::parse('2026-12-19', 'UTC')); $day->addDay()) {
            foreach (['00:00:00', '12:00:00', '23:59:59'] as $time) {
                [$from, $to] = $this->target($day->format('Y-m-d') . ' ' . $time);
                $this->assertTrue($from <= $day->format('Y-m-d') . ' ' . $time && $to >= $day->format('Y-m-d') . ' ' . $time, $day->toDateString() . " {$time} lies inside its own window");
                $windows[$from . ' .. ' . $to] = [substr($from, 0, 10), substr($to, 0, 10)];
            }
        }

        $this->assertSame(self::PERIODS, array_values($windows), 'the four periods of the timeline, nothing else');
        for ($i = 1; $i < count(self::PERIODS); $i++) {
            $this->assertSame(Carbon::parse(self::PERIODS[$i - 1][1], 'UTC')->addDay()->toDateString(), self::PERIODS[$i][0], 'each period opens the day after the one before it closes');
        }
    }

    public function test_the_instants_at_the_edges_belong_to_the_period_the_spec_says(): void
    {
        $this->assertSame(['2026-11-28 00:00:00', '2026-12-04 23:59:59'], $this->target('2026-12-04 23:59:59'), 'a gift at 12-04 23:59:59 is in the old week');
        $this->assertSame(['2026-12-05 00:00:00', '2026-12-12 23:59:59'], $this->target('2026-12-05 00:00:00'), 'at 12-05 00:00:00 the first new week');
        $this->assertSame(['2026-12-05 00:00:00', '2026-12-12 23:59:59'], $this->target('2026-12-12 23:59:59'), 'at 12-12 23:59:59 still the first new week');
        $this->assertSame(['2026-12-13 00:00:00', '2026-12-19 23:59:59'], $this->target('2026-12-13 00:00:00'), 'at 12-13 00:00:00 the next Sunday week');
    }

    public function test_the_host_level_reads_the_same_periods_as_the_target(): void
    {
        for ($day = Carbon::parse('2026-11-21 12:00:00', 'UTC'); $day->lte(Carbon::parse('2026-12-19 12:00:00', 'UTC')); $day->addDay()) {
            [$from, $to] = HostLevelWinner::weeklyWindow($day->copy());
            $this->assertSame($this->target($day->format('Y-m-d H:i:s')), [$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s')], $day->toDateString());
        }
        Carbon::setTestNow(Carbon::parse('2026-12-04 23:59:59', 'UTC'));
        $this->assertSame('2026-11-28', HostLevelWinner::periodKeyFor('weekly'));
        Carbon::setTestNow(Carbon::parse('2026-12-05 00:00:00', 'UTC'));
        $this->assertSame('2026-12-05', HostLevelWinner::periodKeyFor('weekly'), 'the claim key of the first new week is its first day, 12-05');
    }

    /** the salaries: the close pass settles the window that just ended, once; a second run settles nothing */
    public function test_the_close_pass_settles_the_open_week_once_then_the_first_new_week_once(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-05 10:00:00', 'UTC'));
        Artisan::call('agencies:close-target-window');
        $this->assertSame(['2026-11-28'], $this->ledgerStarts(), 'the week open at the deploy is closed on 12-05, 11-28..12-04');
        $row = DB::table('target_earning_window_closes')->where('window_start', '2026-11-28')->first();
        $this->assertSame(['2026-12-04', 'closed', 1], [substr((string) $row->window_end, 0, 10), $row->status, (int) $row->runs]);

        Carbon::setTestNow(Carbon::parse('2026-12-05 10:10:00', 'UTC'));
        Artisan::call('agencies:close-target-window');
        $this->assertSame(1, (int) DB::table('target_earning_window_closes')->where('window_start', '2026-11-28')->value('runs'), 'the next ten-minute tick settles nothing again');

        Carbon::setTestNow(Carbon::parse('2026-12-13 10:00:00', 'UTC'));
        Artisan::call('agencies:close-target-window');
        $this->assertSame(['2026-11-28', '2026-12-05'], $this->ledgerStarts(), 'the first new week is closed on 12-13: 12-05..12-12, 8 days, one row');
        $row = DB::table('target_earning_window_closes')->where('window_start', '2026-12-05')->first();
        $this->assertSame(['2026-12-12', 'closed', 1], [substr((string) $row->window_end, 0, 10), $row->status, (int) $row->runs]);
        $this->assertSame(1, (int) DB::table('target_earning_window_closes')->where('window_start', '2026-11-28')->value('runs'), 'and the old week is not touched');
    }

    /** SPEC case 6: the week before the open one was paid by the old schedule before the deploy: the Sunday pass pays 11-28..12-04 only, nothing before */
    public function test_when_the_week_before_was_paid_the_close_after_the_deploy_opens_no_window_for_it(): void
    {
        DB::table('target_earning_window_closes')->insert([
            'period_type' => TargetPeriod::WEEKLY, 'window_start' => '2026-11-21', 'window_end' => '2026-11-27', 'status' => 'closed', 'runs' => 1,
            'started_at' => now(), 'closed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        TargetPeriod::forgetSettled();
        Carbon::setTestNow(Carbon::parse('2026-12-03 10:00:00', 'UTC'));
        Artisan::call('agencies:close-target-window');
        $this->assertSame(['2026-11-21'], $this->ledgerStarts(), 'between the deploy and the end of the open week the window that just ended is the paid one: nothing is opened for it');

        Carbon::setTestNow(Carbon::parse('2026-12-05 10:00:00', 'UTC'));
        Artisan::call('agencies:close-target-window');
        $this->assertSame(['2026-11-21', '2026-11-28'], $this->ledgerStarts());
    }

    /** SPEC case 7: a server that already served the Sunday weeks (a closed window from 11-28 on) has no cutover: pure Sunday weeks, keyed 11-29 */
    public function test_a_server_that_already_served_the_sunday_weeks_keeps_pure_sunday_weeks(): void
    {
        DB::table('settings')->where('key', Boundaries::CUTOVER_KEY)->delete();
        Boundaries::flush();
        DB::table('target_earning_window_closes')->insert([
            'period_type' => TargetPeriod::WEEKLY, 'window_start' => '2026-11-28', 'window_end' => '2026-11-28', 'status' => 'closed', 'runs' => 1,
            'started_at' => now(), 'closed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        TargetPeriod::forgetSettled();

        $this->assertSame(['2026-11-29 00:00:00', '2026-12-05 23:59:59'], $this->target('2026-12-03 10:00:00'));
        $this->assertSame(['2026-12-06 00:00:00', '2026-12-12 23:59:59'], $this->target('2026-12-06 00:00:00'));
        $this->assertSame(['2026-12-13 00:00:00', '2026-12-19 23:59:59'], $this->target('2026-12-15 00:00:00'));
    }
}
