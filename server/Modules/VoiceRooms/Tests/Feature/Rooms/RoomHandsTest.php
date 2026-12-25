<?php

namespace Modules\VoiceRooms\Tests\Feature\Rooms;

use Modules\RoomPk\Entities\Pk;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\VoiceRooms\Services\RoomHands;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * U5: what happens to a person's seat and presence when they leave a voice room lives with the voice rooms
 * (Modules\VoiceRooms\Services\RoomHands), moved unchanged out of the base's Common. These run it on real rows.
 */
class RoomHandsTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;

    use AppliesPanelBans;
    use \Modules\VoiceRooms\Tests\Concerns\BuildsRoomsAndStreams;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('needs the MySQL schema');
        }
        // the mic hours of a day are cut at midnight: a test that runs in the first hours of the day must not lose them (Laravel clears the frozen clock in tearDown)
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::today(config('app.timezone'))->setTime(12, 0));
    }

    protected function tearDown(): void
    {
        \App\Support\FeatureCalls::flush();
        parent::tearDown();
    }

    private function visit(int $roomId, $user): void
    {
        DB::table('room_visitors')->insert(['room_id' => $roomId, 'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function seat(int $roomId, $user, int $position = 1): void
    {
        DB::table('room_microphones')->insert(['room_id' => $roomId, 'user_id' => $user->id, 'position' => $position, 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_the_base_no_longer_carries_these_calls(): void
    {
        foreach (['quit_hand', 'quit_hand_2', 'go_microphone_hand', 'go_microphone_hand_2', 'delMicHand', 'calcTime'] as $old) {
            // the old RoomTrait is gone: the base carries none of these calls any more
            $this->assertFalse(method_exists(\App\Helpers\Common::class, $old), "$old moved to the voice rooms");
        }
    }

    public function test_a_visitor_leaving_comes_out_of_the_list_and_off_the_mic(): void
    {
        $owner = User::factory()->create();
        $a = User::factory()->create();
        $b = User::factory()->create();
        $rid = $this->roomOwnedBy($owner, ['type' => 'audio']);
        $this->visit($rid, $a);
        $this->visit($rid, $b);
        $this->seat($rid, $a);
        DB::table('mics')->insert(['user_id' => $a->id, 'created_at' => now(), 'updated_at' => now()]);

        $left = RoomHands::quitHand2($owner->id, $a->id);

        $this->assertSame((string) $b->id, trim((string) $left, ','), 'the others stay');
        $this->assertSame(0, DB::table('room_microphones')->where('room_id', $rid)->where('user_id', $a->id)->count(), 'off the mic');
        $this->assertSame(0, DB::table('mics')->where('user_id', $a->id)->count(), 'mic row cleared');
    }

    public function test_someone_who_is_not_in_the_room_changes_nothing(): void
    {
        $owner = User::factory()->create();
        $inside = User::factory()->create();
        $stranger = User::factory()->create();
        $rid = $this->roomOwnedBy($owner, ['type' => 'audio']);
        $this->visit($rid, $inside);
        $this->seat($rid, $inside);
        DB::table('mics')->insert(['user_id' => $stranger->id, 'created_at' => now(), 'updated_at' => now()]);

        $list = RoomHands::quitHand2($owner->id, $stranger->id);

        $this->assertSame((string) $inside->id, (string) $list);
        $this->assertSame(1, DB::table('mics')->where('user_id', $stranger->id)->count(), 'a stranger is refused before anything is cleared');
        $this->assertSame(1, DB::table('room_microphones')->where('room_id', $rid)->count(), 'the seat of the one inside is untouched');
    }

    public function test_the_owner_leaving_closes_the_room_for_listing(): void
    {
        $owner = User::factory()->create();
        $rid = $this->roomOwnedBy($owner, ['type' => 'audio', 'is_afk' => 1]);

        RoomHands::quitHand2($owner->id, $owner->id);

        $this->assertSame(0, (int) DB::table('rooms')->where('id', $rid)->value('is_afk'));
    }

    public function test_a_room_that_does_not_exist_answers_empty(): void
    {
        $this->assertSame('', RoomHands::quitHand(2147483000, 1));
        $this->assertSame('', RoomHands::quitHand2(2147483000, 1));
        $this->assertSame(0, RoomHands::goMicrophoneHand2(2147483000, 1));
    }

    #[Group('needs:RoomPk')]
    public function test_leaving_the_mic_updates_the_running_pk_seats_and_clears_the_timer(): void
    {
        $owner = User::factory()->create();
        $a = User::factory()->create();
        $b = User::factory()->create();
        $rid = $this->roomOwnedBy($owner, ['type' => 'audio']);
        $this->seat($rid, $a, 1);
        $this->seat($rid, $b, 2);
        Pk::create(['room_id' => $rid, 'status' => 1, 'mics' => 'old', 'end_at' => now()->addMinutes(5)]);
        if (\Illuminate\Support\Facades\Schema::hasTable('time_logs')) DB::table('time_logs')->insert(['uid' => $owner->id, 'user_id' => $a->id, 'time' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame(1, RoomHands::goMicrophoneHand2($owner->id, $a->id));

        $this->assertSame(0, DB::table('room_microphones')->where('room_id', $rid)->where('user_id', $a->id)->count());
        $this->assertSame(1, DB::table('room_microphones')->where('room_id', $rid)->where('user_id', $b->id)->count(), 'only his seat');
        $this->assertSame("{$b->id}#0", Pk::where('room_id', $rid)->value('mics'), 'the pk sees the seats that are left');
        if (\Illuminate\Support\Facades\Schema::hasTable('time_logs')) $this->assertSame(0, DB::table('time_logs')->where('uid', $owner->id)->where('user_id', $a->id)->count());
    }

    public function test_a_user_not_on_a_mic_leaves_nothing_to_undo(): void
    {
        $owner = User::factory()->create();
        $a = User::factory()->create();
        $this->roomOwnedBy($owner, ['type' => 'audio']);

        $this->assertSame(0, RoomHands::goMicrophoneHand2($owner->id, $a->id));
    }

    public function test_del_mic_hand_clears_only_that_users_mic_rows(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        DB::table('mics')->insert([
            ['user_id' => $a->id, 'created_at' => now(), 'updated_at' => now()],
            ['user_id' => $b->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        RoomHands::delMicHand($a->id);

        $this->assertSame(0, DB::table('mics')->where('user_id', $a->id)->count());
        $this->assertSame(1, DB::table('mics')->where('user_id', $b->id)->count());
    }

    #[Group('needs:AgencyApp')]
    public function test_calc_time_closes_the_open_timer_and_counts_a_day_after_an_hour(): void
    {
        $this->requireFeatures('AgencyApp');
        $user = User::factory()->create(['today_days' => 0]);
        $id = DB::table('live_times')->insertGetId([
            'uid' => $user->id, 'start_time' => now()->timestamp - 7300, 'end_time' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);

        RoomHands::calcTime($user->id);

        $row = DB::table('live_times')->find($id);
        $this->assertNotNull($row->end_time);
        $this->assertEqualsWithDelta(2.03, (float) $row->hours, 0.05);
        $this->assertSame(1, (int) DB::table('users')->where('id', $user->id)->value('today_days'));
    }

    /** users.today_days is the agencies' column: closing the timer after an hour must not name it when nobody answers (it was an Unknown column 500) */
    public function test_closing_the_timer_after_an_hour_works_without_the_agencies_column(): void
    {
        $user = User::factory()->create();
        $id = $this->openTimer($user->id, 3);
        \App\Support\FeatureCalls::flush();

        RoomHands::calcTime($user->id);

        $this->assertNotNull(DB::table('live_times')->find($id)->end_time);
    }

    #[Group('needs:AgencyApp')]
    public function test_calc_time_with_no_open_timer_does_nothing(): void
    {
        $this->requireFeatures('AgencyApp');
        $user = User::factory()->create(['today_days' => 0]);

        RoomHands::calcTime($user->id);

        $this->assertSame(0, (int) DB::table('users')->where('id', $user->id)->value('today_days'));
    }

    /** The hours a day needs (the agencies' `hours_days` setting; two when it was never set): these cases pin the rule for one hour. */
    private function dayNeedsHours(string $hours): void
    {
        (new \App\Services\SettingsService())->set('hours_days', $hours);
        \Illuminate\Support\Facades\Cache::flush();
    }

    private function openTimer(int $uid, float $hoursAgo, $createdAt = null): int
    {
        return DB::table('live_times')->insertGetId([
            'uid' => $uid, 'start_time' => now()->timestamp - (int) round($hoursAgo * 3600), 'end_time' => null,
            'created_at' => $createdAt ?? now(), 'updated_at' => now(),
        ]);
    }

    #[Group('needs:AgencyApp')]
    public function test_an_hour_and_a_half_sets_the_day_counter_when_a_day_needs_one_hour(): void
    {
        $this->requireFeatures('AgencyApp');
        $this->dayNeedsHours('1');
        $user = User::factory()->create(['today_days' => 0]);
        $id = $this->openTimer($user->id, 1.5);

        RoomHands::calcTime($user->id);

        $this->assertEqualsWithDelta(1.5, (float) DB::table('live_times')->find($id)->hours, 0.02);
        $this->assertSame(1, (int) DB::table('users')->where('id', $user->id)->value('today_days'));
    }

    #[Group('needs:AgencyApp')]
    public function test_under_the_hours_of_a_day_does_not_set_it_but_two_short_sessions_that_add_up_do(): void
    {
        $this->requireFeatures('AgencyApp');
        $this->dayNeedsHours('1');
        $user = User::factory()->create(['today_days' => 0]);
        $this->openTimer($user->id, 0.6);
        RoomHands::calcTime($user->id);
        $this->assertSame(0, (int) DB::table('users')->where('id', $user->id)->value('today_days'), '36 minutes is not a day');

        $this->openTimer($user->id, 0.6);
        RoomHands::calcTime($user->id);
        $this->assertSame(1, (int) DB::table('users')->where('id', $user->id)->value('today_days'), 'the day adds up');
    }

    #[Group('needs:AgencyApp')]
    public function test_a_day_that_already_counted_is_not_set_again(): void
    {
        $this->requireFeatures('AgencyApp');
        $user = User::factory()->create(['today_days' => 5]);
        $this->openTimer($user->id, 3);

        RoomHands::calcTime($user->id);

        $this->assertSame(5, (int) DB::table('users')->where('id', $user->id)->value('today_days'), 'only a 0 is set');
    }

    /** An open timer is found whatever day it was opened (its hours are cut at midnight, each day its own): it is closed, not left running. */
    #[Group('needs:AgencyApp')]
    public function test_a_timer_opened_yesterday_is_closed_too(): void
    {
        $this->requireFeatures('AgencyApp');
        $user = User::factory()->create(['today_days' => 0]);
        $id = $this->openTimer($user->id, 3, now()->subDay());

        RoomHands::calcTime($user->id);

        $this->assertNotNull(DB::table('live_times')->find($id)->end_time, 'closed, whatever day it was opened');
    }

    /** A session that crosses midnight is cut there: the hours before it belong to yesterday and must not make today a counted day. */
    #[Group('needs:AgencyApp')]
    public function test_the_hours_of_yesterdays_timer_are_not_counted_in_todays_day(): void
    {
        $this->requireFeatures('AgencyApp');
        $this->dayNeedsHours('2');
        $user = User::factory()->create(['today_days' => 0]);
        // 00:30 now, the timer opened at 22:30: two hours in all, 1.5 of them yesterday and 0.5 today
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2026-11-21 00:30:00', config('app.timezone')));
        try {
            $started = \Illuminate\Support\Carbon::parse('2026-11-20 22:30:00', config('app.timezone'));
            DB::table('live_times')->insert([
                'uid' => $user->id, 'start_time' => $started->timestamp, 'end_time' => null,
                'created_at' => $started, 'updated_at' => $started,
            ]);

            RoomHands::calcTime($user->id);

            $this->assertEqualsWithDelta(0.5, (float) DB::table('live_times')->where('uid', $user->id)->where('created_at', '>=', '2026-11-21 00:00:00')->sum('hours'), 0.02, 'today holds only the half hour after midnight');
            $this->assertEqualsWithDelta(1.5, (float) DB::table('live_times')->where('uid', $user->id)->where('created_at', '<', '2026-11-21 00:00:00')->sum('hours'), 0.02);
            $this->assertSame(0, (int) DB::table('users')->where('id', $user->id)->value('today_days'), 'two hours in all, but only half an hour of them are today');
        } finally {
            \Illuminate\Support\Carbon::setTestNow();
        }
    }

    #[Group('needs:AgencyApp')]
    public function test_another_users_hours_are_not_counted_for_this_user(): void
    {
        $this->requireFeatures('AgencyApp');
        $me = User::factory()->create(['today_days' => 0]);
        $other = User::factory()->create(['today_days' => 0]);
        DB::table('live_times')->insert([
            'uid' => $other->id, 'start_time' => now()->timestamp - 20000, 'end_time' => now()->timestamp - 10000, 'hours' => '2.78',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->openTimer($me->id, 0.4);

        RoomHands::calcTime($me->id);

        $this->assertSame(0, (int) DB::table('users')->where('id', $me->id)->value('today_days'), 'his 2.78 hours are not mine');
        $this->assertSame(0, (int) DB::table('users')->where('id', $other->id)->value('today_days'));
    }

    public function test_a_timer_belonging_to_another_user_is_left_open(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $id = $this->openTimer($other->id, 2);

        RoomHands::calcTime($me->id);

        $this->assertNull(DB::table('live_times')->find($id)->end_time);
    }

    public function test_the_first_flavour_of_leaving_does_the_same_for_the_visitor_list(): void
    {
        $owner = User::factory()->create();
        $a = User::factory()->create();
        $b = User::factory()->create();
        $rid = $this->roomOwnedBy($owner, ['type' => 'audio']);
        $this->visit($rid, $a);
        $this->visit($rid, $b);
        DB::table('mics')->insert(['user_id' => $a->id, 'created_at' => now(), 'updated_at' => now()]);

        $left = RoomHands::quitHand($owner->id, $a->id);

        $this->assertSame((string) $b->id, trim((string) $left, ','));
        $this->assertSame(0, DB::table('mics')->where('user_id', $a->id)->count());
    }

    public function test_the_first_flavour_refuses_a_stranger_and_lets_the_owner_close_the_room(): void
    {
        $owner = User::factory()->create();
        $inside = User::factory()->create();
        $stranger = User::factory()->create();
        $rid = $this->roomOwnedBy($owner, ['type' => 'audio', 'is_afk' => 1]);
        $this->visit($rid, $inside);
        DB::table('mics')->insert(['user_id' => $stranger->id, 'created_at' => now(), 'updated_at' => now()]);

        RoomHands::quitHand($owner->id, $stranger->id);
        $this->assertSame(1, DB::table('mics')->where('user_id', $stranger->id)->count(), 'refused before any clearing');
        $this->assertSame(1, (int) DB::table('rooms')->where('id', $rid)->value('is_afk'), 'a stranger does not close the room');

        RoomHands::quitHand($owner->id, $owner->id);
        $this->assertSame(0, (int) DB::table('rooms')->where('id', $rid)->value('is_afk'));
    }

    public function test_the_old_column_flavour_of_the_mic_leave_changes_nothing_in_this_schema(): void
    {
        $owner = User::factory()->create();
        $a = User::factory()->create();
        $rid = $this->roomOwnedBy($owner, ['type' => 'audio']);
        $this->seat($rid, $a);

        $this->assertSame(0, RoomHands::goMicrophoneHand($owner->id, $a->id), 'the user is not in the room microphone column');

        $this->assertSame(1, DB::table('room_microphones')->where('room_id', $rid)->where('user_id', $a->id)->count(), 'the seat row stays');
    }

    public function test_it_takes_the_leaving_users_seat_not_the_first_seat_of_the_room(): void
    {
        $owner = User::factory()->create();
        $first = User::factory()->create();
        $leaving = User::factory()->create();
        $rid = $this->roomOwnedBy($owner, ['type' => 'audio']);
        $this->seat($rid, $first, 1);
        $this->seat($rid, $leaving, 2);

        $this->assertSame(1, RoomHands::goMicrophoneHand2($owner->id, $leaving->id));

        $this->assertSame(1, DB::table('room_microphones')->where('room_id', $rid)->where('user_id', $first->id)->count(), 'the first seat is not his');
        $this->assertSame(0, DB::table('room_microphones')->where('room_id', $rid)->where('user_id', $leaving->id)->count());
    }

    public function test_only_an_audio_room_is_asked_about_its_seats(): void
    {
        $owner = User::factory()->create();
        $a = User::factory()->create();
        $rid = $this->roomOwnedBy($owner, ['type' => 'live']);
        $this->seat($rid, $a);

        $this->assertSame(0, RoomHands::goMicrophoneHand2($owner->id, $a->id));

        $this->assertSame(1, DB::table('room_microphones')->where('room_id', $rid)->count(), 'a live room is not touched');
    }
}
