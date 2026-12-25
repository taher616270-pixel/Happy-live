<?php

namespace Modules\VoiceRooms\Tests\Feature;

use Modules\VoiceRooms\Contracts\HostingHours;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The rooms close the open mic timer of today and answer the hours the user has done today (the HostingHours port the base's
 * UserHandling::calcTime asks). These three tests were written against the old agencies-side name and moved here with the code they
 * check; the expectations are unchanged.
 */
class CloseTodayTimerTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;

    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        // a session is cut at midnight: at noon the hours a test opened before now are all of today, whatever time the run starts (Laravel clears the clock in tearDown)
        $this->travelTo(now()->startOfDay()->addHours(12));
    }

    private function timer(int $uid, array $over = []): int
    {
        return DB::table('live_times')->insertGetId(array_merge([
            'uid' => $uid, 'start_time' => now()->timestamp - 7200, 'end_time' => null, 'hours' => null, 'created_at' => now(), 'updated_at' => now(),
        ], $over));
    }
    #[Group('needs:AgencyApp')]
    public function test_closing_the_live_time_ends_todays_open_timer_and_answers_the_hours_of_today(): void
    {
        $this->requireFeatures('AgencyApp');
        $uid = User::factory()->create()->id;
        $done = $this->timer($uid, ['end_time' => now()->timestamp - 100, 'hours' => 1.5, 'start_time' => now()->timestamp - 9000]);
        $open = $this->timer($uid);
        $this->timer($uid, ['created_at' => now()->subDay()->startOfDay()->subHour(), 'end_time' => now()->timestamp - 90000, 'hours' => 9]); // yesterday's hours do not count today
        $projectBefore = (float) (DB::table('realtime_projects')->where('type', 'audio')->whereMonth('created_at', now()->month)->whereYear('created_at', now()->year)->value('used') ?? 0);

        $hours = app(HostingHours::class)->closeTodayTimer($uid);

        $this->assertNotNull($hours, 'the rooms answer the hours of today');
        $this->assertEqualsWithDelta(3.5, (float) $hours, 0.011, 'the closed 2 hours plus the 1.5 done earlier today');
        $closed = DB::table('live_times')->where('id', $open)->first();
        $this->assertEqualsWithDelta(now()->timestamp, (int) $closed->end_time, 5);
        $this->assertEqualsWithDelta(2.0, (float) $closed->hours, 0.01);
        $this->assertEqualsWithDelta(1.5, (float) DB::table('live_times')->where('id', $done)->value('hours'), 0.001);

        $projectAfter = (float) DB::table('realtime_projects')->where('type', 'audio')->whereMonth('created_at', now()->month)->whereYear('created_at', now()->year)->value('used');
        $this->assertEqualsWithDelta(7200, $projectAfter - $projectBefore, 5, 'the month\'s audio project is charged the seconds of the timer');
    }

    public function test_with_no_open_timer_today_nothing_is_closed_and_the_answer_is_null(): void
    {
        $uid = User::factory()->create()->id;
        $this->timer($uid, ['end_time' => now()->timestamp - 10, 'hours' => 1]);

        $this->assertNull(app(HostingHours::class)->closeTodayTimer($uid));
    }

    public function test_every_open_timer_is_closed_none_is_left_running(): void
    {
        $uid = User::factory()->create()->id;
        $older = $this->timer($uid, ['start_time' => now()->timestamp - 10000]);
        $newer = $this->timer($uid, ['start_time' => now()->timestamp - 3600]);

        app(HostingHours::class)->closeTodayTimer($uid);

        $this->assertNotNull(DB::table('live_times')->where('id', $older)->value('end_time'));
        $this->assertNotNull(DB::table('live_times')->where('id', $newer)->value('end_time'));
    }

    #[Group('needs:AgencyApp')]
    public function test_the_live_timer_is_closed_by_the_rooms_and_today_days_follows_its_hours(): void
    {
        $this->requireFeatures('AgencyApp');
        (new \App\Services\SettingsService())->set('hours_days', '2');
        \Illuminate\Support\Facades\Cache::flush();
        $user = \App\Models\User::factory()->create();
        \Illuminate\Support\Facades\DB::table('users')->where('id', $user->id)->update(['today_days' => 0]);
        $asked = [];

        $hours = '1.50'; // below the 2-hour default
        $this->app->instance(\Modules\VoiceRooms\Contracts\HostingHours::class, \Mockery::mock(\Modules\VoiceRooms\Contracts\HostingHours::class, function ($m) use (&$asked, &$hours) {
            $m->shouldReceive('closeTodayTimer')->andReturnUsing(function (int $uid) use (&$asked, &$hours) {
                $asked[] = $uid;

                return $hours === null ? null : (float) $hours;
            });
        }));

        \Modules\VoiceRooms\Services\MicDayTimer::calcTime($user->id);
        $this->assertSame(0, (int) \Illuminate\Support\Facades\DB::table('users')->where('id', $user->id)->value('today_days'));

        $hours = '2.00';
        \Modules\VoiceRooms\Services\MicDayTimer::calcTime($user->id);
        $this->assertSame(1, (int) \Illuminate\Support\Facades\DB::table('users')->where('id', $user->id)->value('today_days'));
        $this->assertSame([$user->id, $user->id], $asked);

        \Illuminate\Support\Facades\DB::table('users')->where('id', $user->id)->update(['today_days' => 0]);
        $hours = null; // no open timer today (or no rooms): nothing to count
        \Modules\VoiceRooms\Services\MicDayTimer::calcTime($user->id);
        $this->assertSame(0, (int) \Illuminate\Support\Facades\DB::table('users')->where('id', $user->id)->value('today_days'), 'no timer, nothing to count');
    }
}
