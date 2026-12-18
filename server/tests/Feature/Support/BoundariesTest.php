<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Support\Boundaries;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Where a day, a week and a month start: 00:00 GMT, Sunday, the 1st, whatever the server's own zone or the language says; and the one frozen week of a
 * server whose old week started on Saturday.
 */
class BoundariesTest extends TestCase
{
    use DatabaseTransactions;

    private string $zone;

    private string $phpZone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->zone = (string) config('app.timezone');
        $this->phpZone = date_default_timezone_get();
        DB::table('settings')->where('key', Boundaries::CUTOVER_KEY)->delete();
        Boundaries::flush();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Carbon::setLocale('en');
        Carbon::getTranslator()->setMessages('ar', ['first_day_of_week' => 0]);
        date_default_timezone_set($this->phpZone);
        config(['app.timezone' => $this->zone]);
        Boundaries::flush();
        parent::tearDown();
    }

    private function utc(string $at): Carbon
    {
        return Carbon::parse($at, 'UTC');
    }

    /** @return array{0: string, 1: string} the two ends as GMT text */
    private function pair(array $r): array
    {
        return [$r[0]->copy()->utc()->format('Y-m-d H:i:s.u'), $r[1]->copy()->utc()->format('Y-m-d H:i:s.u')];
    }

    private function freeze(array $plan): void
    {
        DB::table('settings')->insert(['key' => Boundaries::CUTOVER_KEY, 'value' => json_encode($plan), 'created_at' => now(), 'updated_at' => now()]);
        Boundaries::flush();
    }

    public function test_the_day_the_week_and_the_month_are_gmt_sunday_and_the_first(): void
    {
        foreach (['2026-12-02 00:00:00', '2026-12-02 21:30:45', '2026-11-29 08:00:00', '2026-12-05 23:59:59', '2026-12-31 23:59:59', '2027-01-01 00:00:00', '2026-03-08 12:00:00'] as $at) {
            $now = $this->utc($at);

            $this->assertSame($this->pair([$now->copy()->startOfDay(), $now->copy()->endOfDay()]), $this->pair(Boundaries::window('day', $now)), $at);
            $sunday = $now->copy()->startOfDay()->subDays($now->dayOfWeek);
            $this->assertSame($this->pair([$sunday, $sunday->copy()->addDays(6)->endOfDay()]), $this->pair(Boundaries::window('week', $now)), $at);
            $this->assertSame($this->pair([$now->copy()->startOfMonth(), $now->copy()->endOfMonth()]), $this->pair(Boundaries::window('month', $now)), $at);
            $this->assertSame($now->format('Y-m-d'), Boundaries::today($now), $at);
        }
    }

    public function test_range_ends_where_the_next_one_starts_and_the_half_month_splits_at_the_16th(): void
    {
        $this->assertSame(['2026-12-02 00:00:00.000000', '2026-12-03 00:00:00.000000'], $this->pair(Boundaries::range('day', $this->utc('2026-12-02 21:30:00'))));
        $this->assertSame(['2026-11-29 00:00:00.000000', '2026-12-06 00:00:00.000000'], $this->pair(Boundaries::range('week', $this->utc('2026-12-02 21:30:00'))));
        $this->assertSame(['2026-12-01 00:00:00.000000', '2027-01-01 00:00:00.000000'], $this->pair(Boundaries::range('month', $this->utc('2026-12-31 23:59:59'))));
        $this->assertSame(['2026-12-01 00:00:00.000000', '2026-12-16 00:00:00.000000'], $this->pair(Boundaries::range('fifteen_days', $this->utc('2026-12-15 23:59:59'))));
        $this->assertSame(['2026-12-16 00:00:00.000000', '2027-01-01 00:00:00.000000'], $this->pair(Boundaries::range('fifteen_days', $this->utc('2026-12-16 00:00:00'))));
        $this->assertSame(['2026-02-16 00:00:00.000000', '2026-03-01 00:00:00.000000'], $this->pair(Boundaries::range('fifteen_days', $this->utc('2026-02-20 10:00:00'))));
    }

    public function test_a_server_zone_and_a_language_do_not_move_anything(): void
    {
        $this->assertSame(['2026-11-29 00:00:00.000000', '2026-12-05 23:59:59.999999'], $this->pair(Boundaries::window('week', $this->utc('2026-12-02 21:30:00'))));

        // the server clock and the app zone say Dubai; the language says Saturday is the first day of the week (Carbon 3 takes it from the language)
        config(['app.timezone' => 'Asia/Dubai']);
        date_default_timezone_set('Asia/Dubai');
        Carbon::setLocale('ar');
        Carbon::getTranslator()->setMessages('ar', ['first_day_of_week' => 6]);
        Carbon::setTestNow($this->utc('2026-12-02 21:30:00')); // 01:30 on the 3rd in Dubai

        $this->assertSame('2026-12-02', Boundaries::today());
        $this->assertSame(['2026-12-02 00:00:00.000000', '2026-12-02 23:59:59.999999'], $this->pair(Boundaries::window('day')));
        $this->assertSame(['2026-11-29 00:00:00.000000', '2026-12-05 23:59:59.999999'], $this->pair(Boundaries::window('week')));
        $this->assertSame(['2026-12-01 00:00:00.000000', '2026-12-31 23:59:59.999999'], $this->pair(Boundaries::window('month')));
        $this->assertSame('2026-12-02 00:00:00', Boundaries::startOfDate('2026-12-02')->copy()->utc()->format('Y-m-d H:i:s'));
        // the instants come back in the storage zone, so a query binds them right
        $this->assertSame('Asia/Dubai', Boundaries::range('day')[0]->getTimezone()->getName());
    }

    public function test_a_server_whose_old_week_started_on_saturday_carries_it_once(): void
    {
        $this->freeze(['old_start' => '2026-11-28', 'old_end' => '2026-12-04', 'first_start' => '2026-12-05', 'first_end' => '2026-12-12']);

        $old = ['2026-11-28 00:00:00.000000', '2026-12-05 00:00:00.000000'];
        $first = ['2026-12-05 00:00:00.000000', '2026-12-13 00:00:00.000000'];
        foreach (['2026-11-28 00:00:00', '2026-12-02 21:30:00', '2026-12-04 23:59:59'] as $at) {
            $this->assertSame($old, $this->pair(Boundaries::range('week', $this->utc($at))), $at);
        }
        foreach (['2026-12-05 00:00:00', '2026-12-08 12:00:00', '2026-12-12 23:59:59'] as $at) {
            $this->assertSame($first, $this->pair(Boundaries::range('week', $this->utc($at))), $at);
        }
        $this->assertSame(['2026-12-13 00:00:00.000000', '2026-12-20 00:00:00.000000'], $this->pair(Boundaries::range('week', $this->utc('2026-12-13 00:00:00'))), 'from the Sunday after, the weeks are Sunday to Saturday');
        // the 7 days before the old week stay one whole week (the old schedule may not have paid it before the upgrade)
        foreach (['2026-11-21 00:00:00', '2026-11-27 10:00:00', '2026-11-27 23:59:59'] as $at) {
            $this->assertSame(['2026-11-21 00:00:00.000000', '2026-11-28 00:00:00.000000'], $this->pair(Boundaries::range('week', $this->utc($at))), $at);
        }
        // the Sunday week before that stops where it starts
        $this->assertSame(['2026-11-15 00:00:00.000000', '2026-11-21 00:00:00.000000'], $this->pair(Boundaries::range('week', $this->utc('2026-11-20 10:00:00'))));
        // the day and the month do not know a cutover
        $this->assertSame(['2026-12-05 00:00:00.000000', '2026-12-06 00:00:00.000000'], $this->pair(Boundaries::range('day', $this->utc('2026-12-05 10:00:00'))));
    }

    public function test_no_two_windows_share_a_day_and_none_is_left_out_across_the_cutover(): void
    {
        $this->freeze(['old_start' => '2026-11-28', 'old_end' => '2026-12-04', 'first_start' => '2026-12-05', 'first_end' => '2026-12-12']);

        $previous = null;
        for ($day = $this->utc('2026-11-15 00:00:00'); $day->lt($this->utc('2027-01-10')); $day = $day->copy()->addDay()) {
            [$start, $end] = array_map(fn ($c) => $c->copy()->utc(), Boundaries::range('week', $day->copy()->addHours(7)));
            $this->assertTrue($start <= $day && $day < $end, $day->toDateString() . ' is in its own window');
            if ($previous !== null) {
                $same = $start == $previous[0];
                $this->assertTrue($same ? $end == $previous[1] : $start == $previous[1], $day->toDateString() . ': the window is the one before, or starts where it ended');
            }
            $previous = [$start, $end];
        }
    }

    /** @return array<string, array{0: ?array<string, string>}> */
    public static function weeksAroundTheCutover(): array
    {
        return [
            'a Sunday server has no cutover' => [null],
            'Saturday, window 11-28..12-04' => [['old_start' => '2026-11-28', 'old_end' => '2026-12-04', 'first_start' => '2026-12-05', 'first_end' => '2026-12-12']],
            'Saturday, window 11-21..11-27' => [['old_start' => '2026-11-21', 'old_end' => '2026-11-27', 'first_start' => '2026-11-28', 'first_end' => '2026-12-05']],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('weeksAroundTheCutover')]
    public function test_the_weeks_around_the_cutover_are_joined_with_no_gap_and_no_overlap(?array $plan): void
    {
        if ($plan !== null) {
            $this->freeze($plan);
        }
        $from = $plan === null ? $this->utc('2026-11-01') : $this->utc($plan['old_start'])->subDays(14);
        $to = $plan === null ? $this->utc('2026-12-20') : $this->utc($plan['first_end'])->addDays(3);

        $previous = null;
        $lengths = [];
        for ($day = $from; $day->lt($to); $day = $day->copy()->addDay()) {
            [$start, $end] = array_map(fn ($c) => $c->copy()->utc(), Boundaries::range('week', $day->copy()->addHours(5)));
            $this->assertTrue($start <= $day && $day < $end, $day->toDateString() . ' is in its own week');
            if ($previous !== null) {
                $this->assertTrue($start == $previous[0] ? $end == $previous[1] : $start == $previous[1], $day->toDateString() . ': same week, or starts where the last ended');
            }
            $previous = [$start, $end];
            $lengths[$start->toDateString()] = (int) $start->diffInDays($end);
        }
        if ($plan !== null) {
            $before = $this->utc($plan['old_start'])->subDays(7)->toDateString();
            $this->assertSame(7, $lengths[$before], 'the week before the open one is whole: its first day is not cut');
            $this->assertSame(7, $lengths[$plan['old_start']], 'the open week is whole');
            $this->assertSame((int) $this->utc($plan['first_start'])->diffInDays($this->utc($plan['first_end'])->addDay()), $lengths[$plan['first_start']]);
        }
    }

    public function test_the_plan_for_an_old_week(): void
    {
        $now = $this->utc('2026-12-02 15:00:00'); // Wednesday

        $this->assertNull(Boundaries::planCutover($now, 0), 'Sunday: nothing to carry');
        $this->assertSame(['old_start' => '2026-11-28', 'old_end' => '2026-12-04', 'first_start' => '2026-12-05', 'first_end' => '2026-12-12'], Boundaries::planCutover($now, 6), 'Saturday to Friday: the first week is 8 days');
        $this->assertSame(['old_start' => '2026-11-30', 'old_end' => '2026-12-06', 'first_start' => '2026-12-07', 'first_end' => '2026-12-19'], Boundaries::planCutover($now, 1), 'Monday to Sunday');
        $this->assertSame('2026-12-02', Boundaries::planCutover($this->utc('2026-12-02 00:00:00'), 3)['old_start'], 'the old week starts today');
        $this->assertSame('2026-11-25', Boundaries::planCutover($this->utc('2026-12-01 23:59:59'), 3)['old_start'], 'the day before it starts');
        // every plan: the old week is 7 days, the first new week is at least 7 and ends on a Saturday, and they touch
        foreach ([1, 2, 3, 4, 5, 6] as $dow) {
            $plan = Boundaries::planCutover($now, $dow);
            $this->assertSame(6, (int) $this->utc($plan["old_start"])->diffInDays($this->utc($plan["old_end"])));
            $this->assertSame($this->utc($plan['old_end'])->addDay()->toDateString(), $plan['first_start']);
            $this->assertGreaterThanOrEqual(6, $this->utc($plan['first_start'])->diffInDays($this->utc($plan['first_end'])));
            $this->assertSame(6, $this->utc($plan['first_end'])->dayOfWeek);
        }
    }

    public function test_a_row_that_is_not_a_plan_is_no_cutover(): void
    {
        foreach (['not json', '{"old_start":"2026-11-28"}', '{"old_start":"x","old_end":"y","first_start":"z","first_end":"w"}', ''] as $value) {
            DB::table('settings')->where('key', Boundaries::CUTOVER_KEY)->delete();
            DB::table('settings')->insert(['key' => Boundaries::CUTOVER_KEY, 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);
            Boundaries::flush();

            $this->assertNull(Boundaries::cutover(), (string) $value);
            $this->assertSame(['2026-11-29 00:00:00.000000', '2026-12-06 00:00:00.000000'], $this->pair(Boundaries::range('week', $this->utc('2026-12-02 10:00:00'))));
        }
    }

    public function test_a_read_that_failed_is_not_kept_and_the_next_call_asks_again(): void
    {
        $plan = ['old_start' => '2026-11-28', 'old_end' => '2026-12-04', 'first_start' => '2026-12-05', 'first_end' => '2026-12-12'];
        $this->freeze($plan);
        $real = \Illuminate\Support\Facades\Cache::getFacadeRoot();

        // the cache (or the database behind it) does not answer: no cutover now, and nothing is remembered
        $broken = \Mockery::mock(\Illuminate\Contracts\Cache\Repository::class);
        $broken->shouldReceive('remember')->andThrow(new \RuntimeException('cache is down'));
        $broken->shouldReceive('forget')->andReturn(true);
        \Illuminate\Support\Facades\Cache::swap($broken);
        $this->assertNull(Boundaries::cutover());

        // it answers again: the very same worker sees the frozen week
        \Illuminate\Support\Facades\Cache::swap($real);
        $this->assertSame($plan, Boundaries::cutover());
        $this->assertSame(['2026-11-28 00:00:00.000000', '2026-12-05 00:00:00.000000'], $this->pair(Boundaries::range('week', $this->utc('2026-12-02 10:00:00'))));
    }

    public function test_an_answer_that_there_is_none_is_kept(): void
    {
        $this->assertNull(Boundaries::cutover());
        $this->freeze(['old_start' => '2026-11-28', 'old_end' => '2026-12-04', 'first_start' => '2026-12-05', 'first_end' => '2026-12-12']);
        DB::table('settings')->where('key', Boundaries::CUTOVER_KEY)->delete();
        // flush() forgot the answer when freeze() ran; ask once while there is none, then plant it behind the worker's back
        $this->assertNull(Boundaries::cutover());
        DB::table('settings')->insert(['key' => Boundaries::CUTOVER_KEY, 'value' => json_encode(['old_start' => '2026-11-28', 'old_end' => '2026-12-04', 'first_start' => '2026-12-05', 'first_end' => '2026-12-12']), 'created_at' => now(), 'updated_at' => now()]);
        $this->assertNull(Boundaries::cutover(), 'a real "none" is remembered by the worker until flush()');
    }

    public function test_a_scheduled_task_asked_for_the_gmt_day_runs_on_gmt(): void
    {
        $schedule = new Schedule();

        $event = $schedule->command('inspire')->dailyAt('00:00')->atUtcDay();
        $plain = $schedule->command('inspire')->dailyAt('00:00');

        $this->assertSame('UTC', (string) $event->timezone);
        $this->assertNull($plain->timezone);
    }
}
