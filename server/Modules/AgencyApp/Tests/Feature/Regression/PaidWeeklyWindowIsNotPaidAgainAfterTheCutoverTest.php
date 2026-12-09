<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use App\Support\Boundaries;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod;
use Modules\AgencyApp\Services\Earnings\TargetEarningCloseLedger;
use Modules\AgencyApp\Support\TargetPeriod;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

/**
 * The decisive money case of the one-time week (Youssef, 12-03): Nuo's week was Saturday to Friday. The window 11-21..11-27 was closed and paid, and the code
 * that serves the Sunday weeks went live on 11-28, so 11-28 was closed and paid as a one-day window of its own. After the upgrade writes `week_cutover` (the
 * open week 11-28..12-04, then 12-05..12-12), or when it writes none, what key does a paid day have, and is a day paid twice?
 *
 * The week is App\Support\Boundaries' (the week before the open one keeps its real 7 days). What it cannot know is what was PAID: that is the ledger of closed
 * weekly windows (target_earning_window_closes), and TargetPeriod reads it, only to take out of a week the days already inside a closed window. So:
 *  - a day inside a closed window has that window's key (11-21 for 11-21..11-27, 11-28 for 11-28), never the key of a Sunday week cut at the cutover (11-22);
 *  - the open window starts the day after the last closed one (11-29, the key the Sunday weeks already gave it) and runs to the cutover's end (12-04): six days, once.
 *
 * `agencies:close-target-window` runs every ten minutes and settles "the window that just ended", the window of ONE SECOND BEFORE the open one opened. If its key
 * were not a closed one there would be no row for it, and the pass would claim a new window and calculate every host on the same days.
 */
class PaidWeeklyWindowIsNotPaidAgainAfterTheCutoverTest extends AgencyRegressionTestCase
{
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
        $this->putSetting(AgencyTargetPeriod::SETTING_KEY, TargetPeriod::WEEKLY);
        $this->closed('2026-11-21', '2026-11-27');   // closed and paid before the upgrade
        Boundaries::flush();
        TargetPeriod::forgetSettled();
    }

    /** the upgrade of 12-03 on a Saturday-to-Friday server: the open week is 11-28 .. 12-04, the first new week 12-05 .. 12-12 */
    private function cutover(): void
    {
        $this->putSetting(Boundaries::CUTOVER_KEY, json_encode(Boundaries::planCutover(Carbon::parse('2026-12-03 10:00:00', 'UTC'), Carbon::SATURDAY)));
        Boundaries::flush();
    }

    private function closed(string $start, string $end): void
    {
        DB::table('target_earning_window_closes')->insert([
            'period_type' => TargetPeriod::WEEKLY, 'window_start' => $start, 'window_end' => $end, 'status' => 'closed', 'runs' => 1,
            'started_at' => now(), 'closed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        TargetPeriod::forgetSettled();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Cache::flush();
        Boundaries::flush();

        parent::tearDown();
    }

    private function putSetting(string $key, string $value): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        Cache::forget($key);
        \App\Helpers\Common::forgetSettingCaches($key);
    }

    /** @return array{0: string, 1: string} */
    private function window(string $at): array
    {
        [$from, $to] = TargetPeriod::bounds(TargetPeriod::WEEKLY, Carbon::parse($at, 'UTC'));

        return [$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s')];
    }

    /** @return list<string> the window starts of the weekly rows of the ledger */
    private function ledgerStarts(): array
    {
        return DB::table('target_earning_window_closes')->where('period_type', TargetPeriod::WEEKLY)->orderBy('window_start')->pluck('window_start')->map(fn ($d) => substr((string) $d, 0, 10))->all();
    }

    public function test_every_day_of_the_paid_window_still_has_the_key_it_was_paid_under(): void
    {
        $this->cutover();

        foreach (['2026-11-21 00:00:00', '2026-11-22 09:00:00', '2026-11-26 12:00:00', '2026-11-27 23:59:59'] as $at) {
            $this->assertSame(['2026-11-21 00:00:00', '2026-11-27 23:59:59'], $this->window($at), "{$at} is in the window that was paid, keyed 11-21, never 11-22");
        }
    }

    public function test_from_the_cutover_on_the_weeks_are_the_cutovers_when_nothing_closed_is_in_them(): void
    {
        $this->cutover();

        $this->assertSame(['2026-11-28 00:00:00', '2026-12-04 23:59:59'], $this->window('2026-11-28 00:00:00'));
        $this->assertSame(['2026-11-28 00:00:00', '2026-12-04 23:59:59'], $this->window('2026-12-03 10:00:00'));
        $this->assertSame(['2026-12-05 00:00:00', '2026-12-12 23:59:59'], $this->window('2026-12-05 00:00:00'));
    }

    public function test_the_key_of_the_week_before_the_open_one_is_the_boundaries_with_no_row_of_the_ledger_to_say_so(): void
    {
        $this->cutover();
        DB::table('target_earning_window_closes')->where('window_start', '2026-11-21')->delete();
        TargetPeriod::forgetSettled();

        $this->assertSame(['2026-11-21 00:00:00', '2026-11-27 23:59:59'], $this->window('2026-11-27 23:59:59'));
        $this->assertSame(['2026-11-15 00:00:00', '2026-11-20 23:59:59'], $this->window('2026-11-18 12:00:00'), 'the Sunday week before it stops where it starts');
    }

    /** Nuo as the ledger has it: 11-21..11-27 (7 days) and 11-28..11-28 (one day) closed, then the cutover of the open week 11-28..12-04 */
    public function test_nuo_with_the_cutover_the_one_day_window_is_not_paid_again_and_the_rest_of_the_open_week_is_paid_once(): void
    {
        $this->closed('2026-11-28', '2026-11-28');
        $this->cutover();

        $this->assertSame(['2026-11-28 00:00:00', '2026-11-28 23:59:59'], $this->window('2026-11-28 15:00:00'), '11-28 keeps its own closed window: it is not in the open week again');
        foreach (['2026-11-29 00:00:00', '2026-12-01 12:00:00', '2026-12-03 10:00:00', '2026-12-04 23:59:59'] as $at) {
            $this->assertSame(['2026-11-29 00:00:00', '2026-12-04 23:59:59'], $this->window($at), "{$at}: the open window starts the day after the closed one, keyed 11-29, six days, paid once");
        }
        $this->assertSame(['2026-12-05 00:00:00', '2026-12-12 23:59:59'], $this->window('2026-12-05 00:00:00'));
    }

    /** Nuo as it is today, before any cutover reaches it: the Sunday weeks have served since 11-28 */
    public function test_nuo_with_no_cutover_a_closed_day_keeps_its_key_and_the_open_week_is_the_sunday_week(): void
    {
        $this->closed('2026-11-28', '2026-11-28');

        $this->assertSame(['2026-11-21 00:00:00', '2026-11-27 23:59:59'], $this->window('2026-11-25 10:00:00'));
        $this->assertSame(['2026-11-28 00:00:00', '2026-11-28 23:59:59'], $this->window('2026-11-28 10:00:00'));
        $this->assertSame(['2026-11-29 00:00:00', '2026-12-05 23:59:59'], $this->window('2026-12-03 10:00:00'));
    }

    public function test_the_close_pass_after_the_cutover_opens_no_second_window_for_the_paid_days(): void
    {
        $this->closed('2026-11-28', '2026-11-28');
        $this->cutover();
        Carbon::setTestNow(Carbon::parse('2026-12-03 10:00:00', 'UTC'));

        Artisan::call('agencies:close-target-window');

        $this->assertSame(['2026-11-21', '2026-11-28'], $this->ledgerStarts(), 'the window that just ended is a closed one (11-28): no row for 11-22 or 11-28..12-04 was claimed, so no host was calculated on those days again');
    }

    /** the day Nuo is in now: without the closed windows being read, the "window that just ended" on 12-03 would be the Sunday week 11-22..11-28, keyed 11-22 */
    public function test_the_close_pass_with_no_cutover_does_not_pay_11_22_to_11_28_again(): void
    {
        $this->closed('2026-11-28', '2026-11-28');
        Carbon::setTestNow(Carbon::parse('2026-12-03 10:00:00', 'UTC'));

        Artisan::call('agencies:close-target-window');

        $this->assertSame(['2026-11-21', '2026-11-28'], $this->ledgerStarts(), 'no row for 11-22: the days of 11-22..11-28 were paid under 11-21 and 11-28');
    }

    /** Youssef 1: the new window is keyed by the day AFTER the closed one, or windowClose() finds the one-day row and takes it for closed (six days of pay lost) */
    public function test_the_close_writes_the_open_window_under_the_day_after_the_closed_one_and_leaves_that_row_alone(): void
    {
        $this->closed('2026-11-28', '2026-11-28');
        Carbon::setTestNow(Carbon::parse('2026-12-06 10:00:00', 'UTC'));

        Artisan::call('agencies:close-target-window');

        $this->assertSame(['2026-11-21', '2026-11-28', '2026-11-29'], $this->ledgerStarts());
        $row = DB::table('target_earning_window_closes')->where('period_type', TargetPeriod::WEEKLY)->where('window_start', '2026-11-29')->first();
        $this->assertSame('2026-12-05', substr((string) $row->window_end, 0, 10), 'the Sunday week 11-29..12-05, keyed 11-29');
        $this->assertSame('closed', $row->status);
        $one = DB::table('target_earning_window_closes')->where('period_type', TargetPeriod::WEEKLY)->where('window_start', '2026-11-28')->first();
        $this->assertSame(['2026-11-28', 1], [substr((string) $one->window_end, 0, 10), (int) $one->runs], 'the one-day row is not touched');
    }

    /** Youssef 2: every path that asks for a window asks the same place, so the screen, the diamonds and the salary are the same days */
    public function test_every_path_that_asks_for_the_window_gets_the_same_days(): void
    {
        $this->closed('2026-11-28', '2026-11-28');
        $at = Carbon::parse('2026-12-03 10:00:00', 'UTC');
        Carbon::setTestNow($at);
        $fmt = fn (array $w) => [$w[0]->format('Y-m-d H:i:s'), $w[1]->format('Y-m-d H:i:s')];
        $expected = ['2026-11-29 00:00:00', '2026-12-05 23:59:59'];

        $this->assertSame($expected, $fmt(TargetPeriod::bounds(TargetPeriod::WEEKLY, $at)));
        $this->assertSame($expected, $fmt(AgencyTargetPeriod::bounds($at)));
        $this->assertSame($expected, $fmt(AgencyTargetPeriod::bounds()), 'the engine, the close and the remaining-diamonds pass ask with no anchor');
        $this->assertSame($expected, $fmt(AgencyTargetPeriod::boundsForMonth(12, 2026)), 'the host centre report asks by month');
        $this->assertSame($expected, $fmt(TargetEarningCloseLedger::window(12, 2026, $at, TargetPeriod::WEEKLY)), 'the ledger of unsettled hosts');
    }

    /** Youssef 3: a closed day in the MIDDLE of the week: the days around it are the window of each side, and no day is in two */
    public function test_a_closed_day_in_the_middle_of_a_week_splits_it_with_no_day_twice(): void
    {
        $this->closed('2026-12-02', '2026-12-02');   // the Wednesday of 11-29..12-05

        $this->assertSame(['2026-11-29 00:00:00', '2026-12-01 23:59:59'], $this->window('2026-11-30 12:00:00'), 'before it: the week up to the day before');
        $this->assertSame(['2026-12-02 00:00:00', '2026-12-02 23:59:59'], $this->window('2026-12-02 12:00:00'), 'the closed day keeps its own window');
        $this->assertSame(['2026-12-03 00:00:00', '2026-12-05 23:59:59'], $this->window('2026-12-04 12:00:00'), 'after it: from the day after');
    }

    /** Youssef 4: a week that is all closed is never an empty window: any day of it answers the closed window, nothing throws and no row is written */
    public function test_a_week_that_is_all_closed_answers_the_closed_window_and_writes_nothing(): void
    {
        $this->closed('2026-11-28', '2026-11-28');
        $this->closed('2026-11-29', '2026-12-05');

        $this->assertSame(['2026-11-29 00:00:00', '2026-12-05 23:59:59'], $this->window('2026-12-03 12:00:00'));
        Carbon::setTestNow(Carbon::parse('2026-12-04 10:00:00', 'UTC'));
        $this->assertSame(0, Artisan::call('agencies:close-target-window'));
        $this->assertSame(['2026-11-21', '2026-11-28', '2026-11-29'], $this->ledgerStarts(), 'no row for an empty window');
    }
}
