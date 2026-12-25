<?php

namespace Modules\VoiceRooms\Tests\Feature;

use App\Models\User;
use App\Services\SettingsService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\VoiceRooms\Contracts\HostingHours;
use Modules\VoiceRooms\Services\MicDayTimer;
use Modules\VoiceRooms\Tests\Concerns\BuildsRoomsAndStreams;
use Modules\VoiceRooms\Tests\Support\RequiresFeatures;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The mic hours decide a host's achieved day and his target salary, so only the server's clock writes them: the time between the moment the
 * mic timer was opened (the seat was taken) and the moment it is closed. A number the app sends writes nothing; a session over midnight gives each
 * day its own row; the timer is found whatever day it was opened; the day is achieved at the `hours_days` setting (never a fixed hour, never an
 * int cut of the hours).
 */
#[\PHPUnit\Framework\Attributes\Group('needs:AgencyApp')]
class MicHoursServerClockTest extends TestCase
{
    use BuildsRoomsAndStreams;
    use DatabaseTransactions;
    use RequiresFeatures;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('needs the MySQL schema');
        }
        Cache::flush();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
            \Modules\VoiceRooms\Http\Middleware\VerifyUtdStreamWebhook::class,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function at(string $when): Carbon
    {
        return Carbon::parse($when, config('app.timezone'));
    }

    /** an open mic timer that was opened at $openedAt */
    private function openTimer(int $uid, string $openedAt): int
    {
        $at = $this->at($openedAt);

        return (int) DB::table('live_times')->insertGetId(['uid' => $uid, 'start_time' => $at->timestamp, 'end_time' => null, 'hours' => null, 'created_at' => $at, 'updated_at' => $at]);
    }

    private function closedRow(int $uid, string $day, float $hours): void
    {
        $at = $this->at($day . ' 10:00:00');
        DB::table('live_times')->insert(['uid' => $uid, 'start_time' => $at->timestamp, 'end_time' => $at->timestamp + (int) ($hours * 3600), 'hours' => $hours, 'created_at' => $at, 'updated_at' => $at]);
    }

    private function hours(): HostingHours
    {
        return app(HostingHours::class);
    }

    private function setHoursDays(string $value): void
    {
        (new SettingsService())->set('hours_days', $value);
        Cache::flush();
    }

    public function test_a_session_from_23_to_01_gives_one_hour_to_each_day(): void
    {
        $uid = User::factory()->create()->id;
        $this->openTimer($uid, '2026-11-15 23:00:00');
        Carbon::setTestNow($this->at('2026-11-16 01:00:00'));

        $today = $this->hours()->closeTodayTimer($uid);

        $this->assertEqualsWithDelta(1.0, $this->hours()->hoursOnDate($uid, '2026-11-15'), 0.011, 'the hour before midnight is yesterday\'s');
        $this->assertEqualsWithDelta(1.0, $this->hours()->hoursOnDate($uid, '2026-11-16'), 0.011, 'the hour after midnight is today\'s');
        $this->assertEqualsWithDelta(1.0, (float) $today, 0.011, 'the answer is the hours of today');
        $this->assertSame(2, DB::table('live_times')->where('uid', $uid)->count(), 'one row for each day');
        $this->assertSame(0, DB::table('live_times')->where('uid', $uid)->whereNull('end_time')->count(), 'nothing is left open');
    }

    public function test_a_long_session_over_midnight_writes_each_day_its_own_hours(): void
    {
        $uid = User::factory()->create()->id;
        $this->openTimer($uid, '2026-11-15 22:00:00');
        Carbon::setTestNow($this->at('2026-11-16 09:00:00'));

        $this->hours()->closeTodayTimer($uid);

        $this->assertEqualsWithDelta(2.0, $this->hours()->hoursOnDate($uid, '2026-11-15'), 0.0001);
        $this->assertEqualsWithDelta(9.0, $this->hours()->hoursOnDate($uid, '2026-11-16'), 0.0001);
        $this->assertSame(2, DB::table('live_times')->where('uid', $uid)->count());
    }

    public function test_an_open_timer_from_yesterday_is_closed_and_its_hours_are_written(): void
    {
        $uid = User::factory()->create()->id;
        $id = $this->openTimer($uid, '2026-11-15 20:00:00');
        Carbon::setTestNow($this->at('2026-11-16 00:30:00'));

        $today = $this->hours()->closeTodayTimer($uid);

        $this->assertNotNull($today, 'it is found though it was opened yesterday');
        $this->assertNotNull(DB::table('live_times')->where('id', $id)->value('end_time'));
        $this->assertEqualsWithDelta(4.0, $this->hours()->hoursOnDate($uid, '2026-11-15'), 0.011);
        $this->assertEqualsWithDelta(0.5, $this->hours()->hoursOnDate($uid, '2026-11-16'), 0.011);
    }

    public function test_a_timer_open_past_twelve_hours_with_no_close_event_is_ended_with_zero_hours(): void
    {
        $uid = User::factory()->create()->id;
        $id = $this->openTimer($uid, '2026-11-13 12:00:00');
        Carbon::setTestNow($this->at('2026-11-16 12:00:00'));
        \Illuminate\Support\Facades\Log::spy();

        $this->hours()->closeTodayTimer($uid);

        $this->assertSame(0.0, $this->hours()->hoursTotal($uid), 'nobody saw him on the mic: not a minute of it is credited');
        $this->assertNotNull(DB::table('live_times')->where('id', $id)->value('end_time'), 'and it is not left running');
        $this->assertSame(1, DB::table('live_times')->where('uid', $uid)->count(), 'no row for a past day');
        \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')->once();
    }

    public function test_a_publish_after_a_forgotten_timer_ends_it_with_zero_and_opens_a_new_timer_that_counts(): void
    {
        $uid = User::factory()->create()->id;
        $forgotten = $this->openTimer($uid, '2026-11-15 20:00:00');
        Carbon::setTestNow($this->at('2026-11-16 09:00:00'));

        $this->webhook('track_published', $uid)->assertOk();

        $old = DB::table('live_times')->where('id', $forgotten)->first();
        $this->assertNotNull($old->end_time, 'the forgotten timer is ended');
        $this->assertEqualsWithDelta(0.0, (float) $old->hours, 0.000001, 'with zero hours');
        $open = DB::table('live_times')->where('uid', $uid)->whereNull('end_time')->get();
        $this->assertCount(1, $open, 'the new session has its own timer');
        $this->assertNotSame($forgotten, (int) $open[0]->id);

        Carbon::setTestNow($this->at('2026-11-16 10:30:00'));
        $this->hours()->closeTodayTimer($uid);
        $this->assertEqualsWithDelta(1.5, $this->hours()->hoursOnDate($uid, '2026-11-16'), 0.0001, 'the real session is not lost');
    }

    public function test_a_publish_while_a_timer_of_a_few_hours_is_open_opens_no_second_one(): void
    {
        $uid = User::factory()->create()->id;
        $open = $this->openTimer($uid, '2026-11-16 06:00:00');
        Carbon::setTestNow($this->at('2026-11-16 09:00:00'));

        $this->webhook('track_published', $uid)->assertOk();

        $this->assertSame(1, DB::table('live_times')->where('uid', $uid)->count());
        $this->assertNull(DB::table('live_times')->where('id', $open)->value('end_time'), 'a three hour timer is a running session');
    }

    public function test_twelve_hours_exactly_is_still_a_session(): void
    {
        $uid = User::factory()->create()->id;
        $this->openTimer($uid, '2026-11-16 00:00:00');
        Carbon::setTestNow($this->at('2026-11-16 12:00:00'));

        $this->hours()->closeTodayTimer($uid);

        $this->assertEqualsWithDelta(12.0, $this->hours()->hoursTotal($uid), 0.0001);
    }

    public function test_a_session_under_thirty_seconds_counts_nothing_and_hours_are_cut_down_to_five_decimals(): void
    {
        $uid = User::factory()->create()->id;
        for ($i = 0; $i < 20; $i++) {
            $this->openTimer($uid, '2026-11-16 10:00:00');
            Carbon::setTestNow($this->at('2026-11-16 10:00:18'));
            $this->hours()->closeTodayTimer($uid);
        }
        $this->assertSame(0.0, $this->hours()->hoursTotal($uid), 'twenty 18-second sessions are not 12 minutes');
        $this->assertSame(0, DB::table('live_times')->where('uid', $uid)->whereNull('end_time')->count());

        $other = User::factory()->create()->id;
        $this->openTimer($other, '2026-11-16 11:00:00');
        Carbon::setTestNow($this->at('2026-11-16 11:01:40'));
        $this->hours()->closeTodayTimer($other);
        $this->assertSame('0.02777', (string) DB::table('live_times')->where('uid', $other)->value('hours'), '100 seconds = 0.027777... hours, cut down, not rounded up');
    }

    public function test_the_stale_timer_command_ends_old_open_timers_with_zero_and_leaves_the_fresh_ones(): void
    {
        $oldUid = User::factory()->create()->id;
        $freshUid = User::factory()->create()->id;
        Carbon::setTestNow($this->at('2026-11-16 20:00:00'));
        $old = $this->openTimer($oldUid, '2026-11-16 06:00:00');
        $fresh = $this->openTimer($freshUid, '2026-11-16 19:00:00');

        $this->artisan('voice-rooms:end-stale-mic-timers', ['--dry-run' => true])->assertExitCode(0);
        $this->assertNull(DB::table('live_times')->where('id', $old)->value('end_time'), 'a dry run changes nothing');

        $this->artisan('voice-rooms:end-stale-mic-timers')->assertExitCode(0);

        $row = DB::table('live_times')->where('id', $old)->first();
        $this->assertNotNull($row->end_time);
        $this->assertEqualsWithDelta(0.0, (float) $row->hours, 0.000001);
        $this->assertNull(DB::table('live_times')->where('id', $fresh)->value('end_time'), 'a timer of one hour is a session');
        $this->artisan('voice-rooms:end-stale-mic-timers')->assertExitCode(0);
    }

    public function test_two_open_timers_credit_the_oldest_session_once_and_end_the_other_with_zero(): void
    {
        $uid = User::factory()->create()->id;
        $older = $this->openTimer($uid, '2026-11-16 10:00:00');
        $newer = $this->openTimer($uid, '2026-11-16 12:00:00');
        Carbon::setTestNow($this->at('2026-11-16 14:00:00'));

        $this->hours()->closeTodayTimer($uid);

        $this->assertEqualsWithDelta(4.0, $this->hours()->hoursTotal($uid), 0.0001, 'four hours on the mic, not six and not eight');
        $this->assertEqualsWithDelta(4.0, (float) DB::table('live_times')->where('id', $older)->value('hours'), 0.0001);
        $this->assertEqualsWithDelta(0.0, (float) DB::table('live_times')->where('id', $newer)->value('hours'), 0.0001);
        $this->assertSame(0, DB::table('live_times')->where('uid', $uid)->whereNull('end_time')->count(), 'none is left running');
    }

    public function test_two_identical_open_timers_are_four_hours_not_eight(): void
    {
        $uid = User::factory()->create()->id;
        $this->openTimer($uid, '2026-11-16 10:00:00');
        $this->openTimer($uid, '2026-11-16 10:00:00');
        Carbon::setTestNow($this->at('2026-11-16 14:00:00'));

        $this->hours()->closeTodayTimer($uid);

        $this->assertEqualsWithDelta(4.0, $this->hours()->hoursTotal($uid), 0.0001);
    }

    public function test_a_close_holding_a_stale_copy_of_the_timer_writes_nothing_the_second_time(): void
    {
        $uid = User::factory()->create()->id;
        $id = $this->openTimer($uid, '2026-11-15 23:00:00');
        Carbon::setTestNow($this->at('2026-11-16 08:00:00'));
        $a = \Modules\VoiceRooms\Entities\LiveTime::query()->find($id);
        $b = \Modules\VoiceRooms\Entities\LiveTime::query()->find($id);
        $close = new \ReflectionMethod(\Modules\VoiceRooms\Services\MicSessions::class, 'close');
        $close->setAccessible(true);
        $now = Carbon::now(config('app.timezone'));

        $close->invoke(null, $a, $now);
        $close->invoke(null, $b, $now);

        $this->assertEqualsWithDelta(9.0, $this->hours()->hoursTotal($uid), 0.0001, 'a 9 hour session is 9 hours however many closers hold it');
        $this->assertSame(2, DB::table('live_times')->where('uid', $uid)->count(), 'one row for each day, written once');
    }

    public function test_every_day_row_of_a_session_over_midnight_raises_its_own_activity_once(): void
    {
        \Illuminate\Support\Facades\Event::fake([\App\Events\Users\UserActivity::class]);
        $uid = User::factory()->create()->id;
        $this->openTimer($uid, '2026-11-15 23:00:00');
        Carbon::setTestNow($this->at('2026-11-16 02:00:00'));

        $this->hours()->closeTodayTimer($uid);

        $events = \Illuminate\Support\Facades\Event::dispatched(\App\Events\Users\UserActivity::class, fn ($e) => $e->kind === 'up_mic' && $e->userId === $uid);
        $this->assertSame(2, $events->count(), 'a row for each day, an activity for each row');
        $amounts = $events->map(fn ($e) => (int) $e[0]->amount)->sort()->values()->all();
        $this->assertEqualsWithDelta(3600, $amounts[0], 2);
        $this->assertEqualsWithDelta(7200, $amounts[1], 2);
        $this->assertCount(2, $events->map(fn ($e) => $e[0]->session)->unique());
    }

    public function test_taking_a_mic_seat_opens_no_timer_only_the_engine_publish_does(): void
    {
        $owner = User::factory()->create();
        $caller = User::factory()->create();
        $roomId = (int) DB::table('rooms')->insertGetId([
            'uid' => $owner->id, 'mode' => 1, 'type' => 'audio', 'numid' => random_int(1000000, 9000000), 'room_name' => 'QA Room',
            'room_status' => 1, 'muted_users' => '', 'created_at' => now(), 'updated_at' => now(),
        ]);
        Sanctum::actingAs($caller);

        $this->postJson('api/rooms/up-microphone', ['room_id' => $roomId, 'owner_id' => $owner->id, 'position' => 2])->assertOk();
        $this->assertSame(0, DB::table('live_times')->where('uid', $caller->id)->count(), 'sitting down is not time on the mic');

        $this->webhook('track_published', $caller->id)->assertOk();
        $this->assertSame(1, DB::table('live_times')->where('uid', $caller->id)->whereNull('end_time')->count(), 'the engine said the audio is up: the timer opens');
        $this->webhook('track_published', $caller->id)->assertOk();
        $this->assertSame(1, DB::table('live_times')->where('uid', $caller->id)->count(), 'and a second publish opens no second timer');
    }

    public function test_the_mic_timer_helper_every_way_out_uses_closes_a_timer_of_yesterday_too(): void
    {
        $uid = User::factory()->create()->id;
        $this->openTimer($uid, '2026-11-15 22:00:00');
        Carbon::setTestNow($this->at('2026-11-16 00:30:00'));

        MicDayTimer::calcTime($uid);
        \Modules\VoiceRooms\Services\RoomHands::calcTime($uid);

        $this->assertSame(0, DB::table('live_times')->where('uid', $uid)->whereNull('end_time')->count());
        $this->assertEqualsWithDelta(2.0, $this->hours()->hoursOnDate($uid, '2026-11-15'), 0.011);
        $this->assertEqualsWithDelta(0.5, $this->hours()->hoursOnDate($uid, '2026-11-16'), 0.011);
        $this->assertSame(2, DB::table('live_times')->where('uid', $uid)->count(), 'a second close adds nothing');
    }

    public function test_the_live_time_endpoint_writes_no_hours_whatever_the_app_sends(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        foreach ([999999, 3600, -5, 'abc'] as $sec) {
            $this->postJson('api/rooms/liveTime', ['sec' => $sec])->assertOk();
        }

        $this->assertSame(0, DB::table('live_times')->where('uid', $user->id)->count(), 'no row from a number the app sent');
        $this->assertSame(0.0, $this->hours()->hoursTotal($user->id));
    }

    public function test_entering_a_room_without_taking_a_mic_writes_no_row(): void
    {
        $this->fakeStreamEngine();
        $owner = User::factory()->create();
        $visitor = User::factory()->create();
        $roomId = $this->roomOwnedBy($owner);

        $this->enterRoom($visitor, $roomId);

        $this->assertSame(0, DB::table('live_times')->where('uid', $visitor->id)->count());
    }

    private function webhook(string $event, int $uid, array $track = ['type' => 0])
    {
        return $this->postJson('/api/utd-stream-webhook', [
            'event' => $event,
            'room' => ['name' => '987654', 'sid' => 'RM_' . uniqid()],
            'participant' => ['identity' => (string) $uid],
            'track' => $track,
        ]);
    }

    public function test_track_unpublished_closes_the_open_timer(): void
    {
        $uid = User::factory()->create()->id;
        $id = $this->openTimer($uid, '2026-11-16 08:00:00');
        Carbon::setTestNow($this->at('2026-11-16 09:30:00'));

        $this->webhook('track_unpublished', $uid)->assertOk();

        $this->assertNotNull(DB::table('live_times')->where('id', $id)->value('end_time'), 'the session is over when the audio track is');
        $this->assertEqualsWithDelta(1.5, $this->hours()->hoursToday($uid), 0.011);
    }

    public function test_track_unpublished_with_the_type_left_out_or_named_still_closes_it(): void
    {
        foreach ([[], ['type' => 'AUDIO'], ['type' => '0']] as $track) {
            DB::table('live_times')->delete();
            $uid = User::factory()->create()->id;
            $id = $this->openTimer($uid, '2026-11-16 08:00:00');
            Carbon::setTestNow($this->at('2026-11-16 09:00:00'));

            $this->webhook('track_unpublished', $uid, $track)->assertOk();

            $this->assertNotNull(DB::table('live_times')->where('id', $id)->value('end_time'), 'track ' . json_encode($track));
        }
    }

    public function test_a_video_track_unpublished_does_not_close_the_mic_timer(): void
    {
        $uid = User::factory()->create()->id;
        $id = $this->openTimer($uid, '2026-11-16 08:00:00');
        Carbon::setTestNow($this->at('2026-11-16 09:00:00'));

        $this->webhook('track_unpublished', $uid, ['type' => 1])->assertOk();

        $this->assertNull(DB::table('live_times')->where('id', $id)->value('end_time'));
    }

    public function test_track_unpublished_closes_a_timer_opened_yesterday_and_writes_both_days(): void
    {
        $uid = User::factory()->create()->id;
        $this->openTimer($uid, '2026-11-15 23:00:00');
        Carbon::setTestNow($this->at('2026-11-16 01:00:00'));

        $this->webhook('track_unpublished', $uid)->assertOk();

        $this->assertEqualsWithDelta(1.0, $this->hours()->hoursOnDate($uid, '2026-11-15'), 0.011);
        $this->assertEqualsWithDelta(1.0, $this->hours()->hoursOnDate($uid, '2026-11-16'), 0.011);
    }

    public function test_the_webhook_does_not_wipe_an_old_open_timer_when_a_new_track_is_published(): void
    {
        $uid = User::factory()->create()->id;
        $old = $this->openTimer($uid, '2026-11-15 22:00:00');
        Carbon::setTestNow($this->at('2026-11-16 00:10:00'));

        $this->webhook('track_published', $uid)->assertOk();

        $this->assertNotNull(DB::table('live_times')->where('id', $old)->first(), 'the hours of that session are not thrown away');
        $this->assertSame(1, DB::table('live_times')->where('uid', $uid)->whereNull('end_time')->count(), 'and there is still one open timer, not two');
    }

    #[Group('needs:AgencyApp')]
    public function test_the_day_is_achieved_at_the_setting_not_at_a_fixed_hour_and_not_by_a_cut_hour(): void
    {
        $this->requireFeatures('AgencyApp');
        $this->setHoursDays('1.5');
        $achieved = User::factory()->create(['today_days' => 0])->id;
        $short = User::factory()->create(['today_days' => 0])->id;
        $this->openTimer($achieved, '2026-11-16 06:00:00');
        $this->openTimer($short, '2026-11-16 08:30:00');
        Carbon::setTestNow($this->at('2026-11-16 07:54:00'));

        MicDayTimer::calcTime($achieved);
        Carbon::setTestNow($this->at('2026-11-16 09:30:00'));
        MicDayTimer::calcTime($short);

        $this->assertSame(1, (int) DB::table('users')->where('id', $achieved)->value('today_days'), '1.9 hours reach a 1.5 setting (the cut int 1 did not)');
        $this->assertSame(0, (int) DB::table('users')->where('id', $short)->value('today_days'), 'one hour does not');
    }

    #[Group('needs:AgencyApp')]
    public function test_one_hour_does_not_make_a_day_when_the_setting_asks_for_two(): void
    {
        $this->requireFeatures('AgencyApp');
        $this->setHoursDays('2');
        $uid = User::factory()->create(['today_days' => 0])->id;
        $this->openTimer($uid, '2026-11-16 08:00:00');
        Carbon::setTestNow($this->at('2026-11-16 09:30:00'));

        MicDayTimer::calcTime($uid);
        \Modules\VoiceRooms\Services\RoomHands::calcTime($uid);

        $this->assertSame(0, (int) DB::table('users')->where('id', $uid)->value('today_days'), 'the old fixed one hour counted it');
    }

    public function test_the_day_counts_of_the_port_read_the_setting(): void
    {
        $uid = User::factory()->create()->id;
        $this->closedRow($uid, '2026-11-10', 1.5);
        $this->closedRow($uid, '2026-11-11', 2.5);

        $this->setHoursDays('2');
        $this->assertSame(1, $this->hours()->daysWithHoursUpTo($uid, '2026-11-12'), 'only the 2.5 day reaches 2');
        $this->assertSame(0, $this->hours()->daysOnDate($uid, '2026-11-01', '2026-11-30', '2026-11-10'));
        $this->assertSame(1, $this->hours()->daysOnDate($uid, '2026-11-01', '2026-11-30', '2026-11-11'));

        $this->setHoursDays('1');
        $this->assertSame(2, $this->hours()->daysWithHoursUpTo($uid, '2026-11-12'));
        $this->assertSame(1, $this->hours()->daysOnDate($uid, '2026-11-01', '2026-11-30', '2026-11-10'));
    }

    public function test_the_days_of_a_window_are_days_not_rows(): void
    {
        $uid = User::factory()->create()->id;
        $this->setHoursDays('2');
        // one achieved day made of three rows, a day with too little, and another achieved day of one row
        $this->closedRow($uid, '2026-11-10', 1.0);
        $this->closedRow($uid, '2026-11-10', 0.6);
        $this->closedRow($uid, '2026-11-10', 0.6);
        $this->closedRow($uid, '2026-11-11', 0.5);
        $this->closedRow($uid, '2026-11-12', 3.0);

        $totals = $this->hours()->windowTotals($uid, '2026-11-01 00:00:00', '2026-11-30 23:59:59');

        $this->assertSame(2, $totals['dnum'], 'two achieved days, not the five rows');
        $this->assertEqualsWithDelta(5.7, (float) $totals['hnum'], 0.011);
    }

    public function test_the_days_of_users_in_the_month_follow_the_setting(): void
    {
        $uid = User::factory()->create()->id;
        $month = Carbon::now(config('app.timezone'));
        $day = $month->copy()->startOfMonth()->addDay()->format('Y-m-d');
        $this->closedRow($uid, $day, 1.5);

        $this->setHoursDays('2');
        $this->assertSame(0, $this->hours()->daysInMonthForUsers([$uid]));
        $this->setHoursDays('1');
        $this->assertSame(1, $this->hours()->daysInMonthForUsers([$uid]));
    }
}
