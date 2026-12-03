<?php

namespace Modules\VoiceRooms\Tests\Feature\Regression;

use App\Admin\Support\DashboardCardScope;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\VoiceRooms\Services\EloquentHostingHours;
use Modules\VoiceRooms\Services\RoomRankBoard;
use Modules\VoiceRooms\Support\SundayWeek;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * Owner decision 11-26: the week always starts on Sunday and ends on Saturday. The room's week (the rank sheet's "this week" tab, the dashboard's weekly rooms and
 * hosting figures) follows it in PHP (an explicit Carbon::SUNDAY / SATURDAY) AND in SQL (YEARWEEK(x, 0) starts on Sunday where WEEK(x, 1) started on Monday), so the
 * window and the buckets can never disagree.
 */
class RoomWeekStartsOnSundayTest extends RegressionTestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_rank_sheets_week_runs_from_sunday_to_saturday(): void
    {
        Carbon::setTestNow('2026-11-29 10:00:00'); // a Sunday: it opens a new week
        [$from, $to] = RoomRankBoard::window(2);

        $this->assertSame('2026-11-29 00:00:00', $from->toDateTimeString(), 'Sunday opens the new week, it is not the last day of the old one');
        $this->assertSame('2026-12-05 23:59:59', $to->toDateTimeString());
    }

    public function test_saturday_is_the_last_day_of_its_week_not_the_sixth(): void
    {
        Carbon::setTestNow('2026-11-28 23:00:00'); // a Saturday
        [$from, $to] = RoomRankBoard::window(2);

        $this->assertSame('2026-11-22 00:00:00', $from->toDateTimeString());
        $this->assertSame('2026-11-28 23:59:59', $to->toDateTimeString());
    }

    public function test_the_week_label_is_the_sunday_week_and_matches_mysql_yearweek_mode_0(): void
    {
        $this->assertSame('2026-W47', SundayWeek::key(Carbon::parse('2026-11-28')), 'a Saturday: the week that began on Sunday 11-22');
        $this->assertSame('2026-W48', SundayWeek::key(Carbon::parse('2026-11-29')), 'the next Sunday opens the next week');
        $this->assertSame(SundayWeek::key(Carbon::parse('2026-12-05')), SundayWeek::key(Carbon::parse('2026-11-29')), 'Sunday to Saturday is one bucket');
        // the days before the first Sunday of a year belong to the last week of the year before
        $this->assertSame('2025-W52', SundayWeek::key(Carbon::parse('2026-01-01')), 'a Thursday, before the first Sunday of 2026');
        $this->assertSame('2026-W01', SundayWeek::key(Carbon::parse('2026-01-04')), 'the first Sunday of 2026');
    }

    public function test_the_hosting_figures_of_a_saturday_and_the_next_sunday_are_two_weeks_in_the_sql_and_the_labels(): void
    {
        if (! Schema::hasTable('live_times') || ! Schema::hasTable('users')) {
            $this->markTestSkipped('required tables missing in the test DB.');
        }
        Carbon::setTestNow('2026-12-02 12:00:00');
        $a = $this->makeUser();
        $b = $this->makeUser();
        foreach ([[$a, '2026-11-28 12:00:00'], [$b, '2026-11-29 12:00:00']] as [$user, $at]) {
            DB::table('live_times')->insert(['uid' => $user->id, 'start_time' => 1, 'created_at' => $at, 'updated_at' => $at]);
        }

        $scope = (new \ReflectionClass(DashboardCardScope::class))->newInstanceWithoutConstructor();
        $byWeek = (new EloquentHostingHours())->activeOwnersByPeriod('week', $scope, true);

        $this->assertSame(1, $byWeek[SundayWeek::key(Carbon::parse('2026-11-28'))] ?? 0, 'Saturday is in the week of Sunday 11-22');
        $this->assertSame(1, $byWeek[SundayWeek::key(Carbon::parse('2026-11-29'))] ?? 0, 'Sunday is in the new week');
    }
}
