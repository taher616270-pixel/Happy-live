<?php

namespace Modules\VoiceRooms\Tests\Feature\VoiceRooms;

use Modules\VoiceRooms\Contracts\HostingHours;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\VoiceRooms\Entities\LiveTime;
use Modules\VoiceRooms\Services\EloquentHostingHours;
use Tests\TestCase;

/**
 * Clean separation (2026-10-21): the mic hours (`live_times`) are the voice rooms'. The agencies (salaries, reports), the dashboards and the
 * base's end-of-day timer read and clear them through the HostingHours port; a base without the rooms binds the Null (no hours, no timer).
 */
class HostingHoursPortTest extends TestCase
{
    use DatabaseTransactions;

    private function hoursDays(string $value): void
    {
        (new \App\Services\SettingsService())->set('hours_days', $value);
        \Illuminate\Support\Facades\Cache::flush();
    }

    private function user(): int
    {
        return DB::table('users')->insertGetId(['name' => 'host ' . uniqid(), 'email' => uniqid() . '@example.test', 'password' => 'x']);
    }

    private function row(int $uid, float $hours, ?string $at = null, bool $open = false): LiveTime
    {
        $row = LiveTime::query()->create([
            'uid' => $uid,
            'start_time' => time() - (int) ($hours * 3600),
            'end_time' => $open ? null : time(),
            'hours' => $hours,
        ]);
        if ($at !== null) {
            DB::table('live_times')->where('id', $row->id)->update(['created_at' => $at]);
        }

        return $row;
    }

    public function test_the_rooms_bind_the_real_answer_and_offer_it_to_the_agencies_by_name(): void
    {
        $this->assertInstanceOf(EloquentHostingHours::class, app(HostingHours::class));

        $uid = $this->user();
        $this->row($uid, 3);
        $this->assertSame('rooms', \App\Support\FeatureCalls::registered()['mic_hours.hours_today'] ?? null);
        $this->assertSame(app(HostingHours::class)->hoursToday($uid), \App\Support\FeatureCalls::call('mic_hours.hours_today', -1.0, $uid));
        $this->assertGreaterThan(0.0, \App\Support\FeatureCalls::call('mic_hours.hours_today', -1.0, $uid));
        $this->assertSame(app(HostingHours::class)->daysWithHoursUpTo($uid, now()->toDateString()), \App\Support\FeatureCalls::call('mic_hours.days_with_hours_up_to', -1, $uid, now()->toDateString()));
    }

    public function test_the_hours_are_summed_by_day_month_window_and_date(): void
    {
        $this->hoursDays('1');
        $uid = $this->user();
        $this->row($uid, 2);
        $this->row($uid, 1.5, now()->subMonths(2)->toDateTimeString());
        $hours = app(HostingHours::class);

        $this->assertSame(2.0, $hours->hoursToday($uid));
        $this->assertSame(2.0, $hours->hoursInMonth($uid, (int) now()->year, (int) now()->month));
        $this->assertSame(3.5, $hours->hoursBetween($uid, now()->subMonths(3), now()->addDay()));
        $this->assertSame(2.0, $hours->hoursOnDate($uid, now()->toDateString()));
        $this->assertSame(2, $hours->daysWithHoursUpTo($uid, now()->toDateString()), "two distinct days, 3.5 hours in all");
        $this->assertSame(1, $hours->daysWithHoursUpTo($uid, now()->subMonth()->toDateString()), 'a month ago only the old day exists, and its 1.5 hours pass the hour');
        $totals = $hours->windowTotals($uid, now()->startOfDay(), now()->endOfDay());
        $this->assertEquals(2.0, $totals['hnum']);
        $this->assertNull($hours->windowTotals($uid, now()->subYears(5), now()->subYears(4)));
    }

    public function test_closing_the_open_timer_answers_the_hours_of_the_day_and_closing_nothing_answers_null(): void
    {
        $uid = $this->user();
        $this->assertNull(app(HostingHours::class)->closeTodayTimer($uid));

        $this->row($uid, 1, null, true);
        $answer = app(HostingHours::class)->closeTodayTimer($uid);

        $this->assertNotNull($answer);
        $this->assertNotNull(LiveTime::query()->where('uid', $uid)->first()->end_time, 'the open timer was closed');
        $this->assertNull(app(HostingHours::class)->closeTodayTimer($uid), 'nothing is open any more');
    }

    public function test_the_typed_reads_of_the_agencies_and_the_grids(): void
    {
        $this->hoursDays('1');
        $a = $this->user();
        $b = $this->user();
        $this->row($a, 2);
        $this->row($a, 3, now()->subMonths(2)->toDateTimeString());
        $this->row($b, 0.5);
        $hours = app(HostingHours::class);

        $this->assertSame(5.0, $hours->hoursTotal($a));
        $this->assertSame(2.5, $hours->hoursInMonthForUsers([$a, $b]));
        $this->assertSame(1, $hours->daysInMonthForUsers([$a, $b]), 'only a has an hour this month');
        $this->assertSame(1, $hours->qualifiedDaysInMonth($a, (int) now()->year, (int) now()->month, 2.0));
        $this->assertSame(0, $hours->qualifiedDaysInMonth($a, (int) now()->year, (int) now()->month, 2.0, true), 'two hours is not MORE than two');
        $this->assertSame([$a => 2.0], $hours->hoursByUserWindows([$a => [now()->startOfDay(), now()->endOfDay()], $b => [now()->subYears(2), now()->subYear()]]));
        $this->assertSame(2.0, $hours->hoursOnDateInWindow($a, now()->subDay(), now()->addDay(), now()->toDateString()));
        $daily = $hours->dailyHours($a, now()->subMonths(3), now()->addDay());
        $this->assertCount(2, $daily);
        $this->assertSame([3.0, 2.0], array_column($daily, 'hours'), 'oldest day first');
    }

    public function test_the_busiest_hour_of_today_is_the_one_most_sessions_started_in(): void
    {
        $uid = $this->user();
        $row = $this->row($uid, 1);
        $this->row($uid, 1);
        DB::table('live_times')->where('id', $row->id)->update(['start_time' => now()->startOfDay()->addHours(5)->timestamp]);
        DB::table('live_times')->where('uid', $uid)->where('id', '!=', $row->id)->update(['start_time' => now()->startOfDay()->addHours(5)->addMinutes(10)->timestamp]);

        $busiest = app(HostingHours::class)->busiestHourToday(fn ($q) => $q->where('users.id', $uid));

        $dbHour = DB::selectOne("select FROM_UNIXTIME(?, '%H') as h", [now()->startOfDay()->addHours(5)->timestamp])->h;
        $this->assertSame($dbHour, $busiest['hour'], 'the hour as the database clock reads it');
        $this->assertSame(2, $busiest['sessions']);
        $this->assertNull(app(HostingHours::class)->busiestHourToday(fn ($q) => $q->where('users.id', -1)));
    }

    public function test_the_mic_hours_relations_of_a_user_come_from_the_rooms(): void
    {
        $uid = $this->user();
        $this->row($uid, 2);
        $user = \App\Models\User::find($uid);

        foreach (['liveTime', 'UserliveTime', 'liveTimes'] as $relation) {
            $this->assertSame(2.0, (float) $user->{$relation}()->sum('hours'), $relation);
        }
    }

    public function test_removing_the_month_keeps_the_other_months(): void
    {
        $uid = $this->user();
        $this->row($uid, 2);
        $this->row($uid, 1.5, now()->subMonths(2)->toDateTimeString());

        app(HostingHours::class)->removeMonth($uid);

        $this->assertSame(1, LiveTime::query()->where('uid', $uid)->count());
        $this->assertSame(0.0, app(HostingHours::class)->hoursToday($uid));
    }
}
