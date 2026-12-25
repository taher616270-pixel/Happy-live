<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\VoiceRooms\Services\RoomHands;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * T(a): the room-hand helpers that lived in RoomTrait (mixed into Common) - quit_hand, quit_hand_2, go_microphone_hand,
 * go_microphone_hand_2, calcTime - pinned with REAL rows before they move to the rooms feature. Every expectation below was measured on
 * the code as it was (on Common, via RoomTrait), then moved to RoomHands unchanged; the same expectations passed on both sides.
 */
class LegacyRoomOpsCharacterizationTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;

    use DatabaseTransactions;

    private const NEW_NAMES = ['quit_hand' => 'quitHand', 'quit_hand_2' => 'quitHand2', 'go_microphone_hand' => 'goMicrophoneHand', 'go_microphone_hand_2' => 'goMicrophoneHand2', 'calcTime' => 'calcTime', 'delMicHand' => 'delMicHand'];

    private function op(string $method, ...$args)
    {
        return RoomHands::{self::NEW_NAMES[$method]}(...$args);
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('needs the MySQL schema');
        }
    }

    private function room(User $owner, array $o = []): int
    {
        return (int) DB::table('rooms')->insertGetId($o + [
            'numid' => (string) random_int(10000000, 99999999), 'uid' => $owner->id, 'room_name' => 'T-A room', 'type' => 'audio',
            'is_afk' => 1, 'microphone' => '', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function visitor(int $roomId, User $u): void
    {
        DB::table('room_visitors')->insertOrIgnore(['room_id' => $roomId, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function seat(int $roomId, User $u, int $position = 1): void
    {
        DB::table('room_microphones')->insert(['room_id' => $roomId, 'user_id' => $u->id, 'position' => $position, 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function visitorsExcept(int $roomId, int ...$except): string
    {
        return implode(',', array_values(array_diff(DB::table('room_visitors')->where('room_id', $roomId)->orderBy('id')->pluck('user_id')->map(fn ($x) => (int) $x)->all(), $except)));
    }

    public function test_quit_hand_answers_the_visitors_left_and_cleans_the_leavers_rows(): void
    {
        $owner = User::factory()->create();
        $a = User::factory()->create();
        $b = User::factory()->create();
        $room = $this->room($owner, ['microphone' => "0,{$a->id},0"]);
        foreach ([$owner, $a, $b] as $u) {
            $this->visitor($room, $u);
        }
        $this->seat($room, $a, 2);
        DB::table('mics')->insert(['roomowner_id' => $owner->id, 'user_id' => $b->id, 'type' => 1, 'created_at' => now(), 'updated_at' => now()]);
        if (\Illuminate\Support\Facades\Schema::hasTable('time_logs')) DB::table('time_logs')->insert(['uid' => $owner->id, 'user_id' => $a->id, 'time' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame('', $this->op('quit_hand', 999999999, $a->id));
        $this->assertSame($this->visitorsExcept($room), $this->op('quit_hand', $owner->id, User::factory()->create()->id));
        $this->assertSame("{$owner->id},{$b->id}", $this->op('quit_hand', $owner->id, $a->id));

        $this->assertSame(1, DB::table('mics')->where('user_id', $b->id)->count());
        $this->assertSame("{$owner->id},{$a->id}", $this->op('quit_hand', $owner->id, $b->id));
        $this->assertSame(0, DB::table('mics')->where('user_id', $b->id)->count());

        $this->assertSame("0,{$a->id},0", DB::table('rooms')->where('id', $room)->value('microphone'));
        $this->assertSame(1, DB::table('room_microphones')->where('room_id', $room)->where('user_id', $a->id)->count());
        if (\Illuminate\Support\Facades\Schema::hasTable('time_logs')) $this->assertSame(1, DB::table('time_logs')->where('uid', $owner->id)->where('user_id', $a->id)->count());

        $this->assertSame("{$a->id},{$b->id}", $this->op('quit_hand', $owner->id, $owner->id));
        $this->assertSame(0, (int) DB::table('rooms')->where('id', $room)->value('is_afk'));
    }

    #[Group('needs:AgencyApp')]
    #[Group('needs:RoomPk')]
    public function test_microphone_hand_2_helpers_and_calc_time(): void
    {
        $this->requireFeatures('AgencyApp');
        $owner = User::factory()->create(['today_days' => 0]);
        $a = User::factory()->create();
        $b = User::factory()->create();
        $room = $this->room($owner, ['microphone' => '0,0,0']);
        foreach ([$owner, $a, $b] as $u) {
            $this->visitor($room, $u);
        }
        $this->seat($room, $a, 2);
        $this->seat($room, $b, 3);
        if (\Illuminate\Support\Facades\Schema::hasTable('time_logs')) DB::table('time_logs')->insert(['uid' => $owner->id, 'user_id' => $a->id, 'time' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $pk = DB::table('pks')->insertGetId(['room_id' => $room, 'status' => 1, 'start_at' => now(), 'end_at' => now()->addHour(), 'mics' => 'x', 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame(0, $this->op('go_microphone_hand_2', $owner->id, User::factory()->create()->id));
        $this->assertSame(1, $this->op('go_microphone_hand_2', $owner->id, $a->id));
        $this->assertSame([(int) $b->id], DB::table('room_microphones')->where('room_id', $room)->pluck('user_id')->map(fn ($x) => (int) $x)->all());
        $this->assertSame("{$b->id}#0", DB::table('pks')->where('id', $pk)->value('mics'));
        if (\Illuminate\Support\Facades\Schema::hasTable('time_logs')) $this->assertSame(0, DB::table('time_logs')->where('user_id', $a->id)->count());

        $this->assertSame("{$owner->id},{$a->id}", $this->op('quit_hand_2', $owner->id, $b->id));
        $this->assertSame(0, DB::table('room_microphones')->where('room_id', $room)->count());
        $this->assertSame('', $this->op('quit_hand_2', 999999999, $b->id));
        $this->assertSame(0, $this->op('go_microphone_hand_2', 999999999, $b->id));
        $this->assertSame(0, $this->op('go_microphone_hand', $owner->id, $b->id));

        // the timer is cut at midnight: pin the clock at noon so the two hours are two hours whatever time the run starts (it read 1.34944 at 01:21)
        \Illuminate\Support\Carbon::setTestNow(now()->startOfDay()->addHours(12));
        $this->beforeApplicationDestroyed(fn () => \Illuminate\Support\Carbon::setTestNow());
        DB::table('live_times')->insert(['uid' => $owner->id, 'start_time' => now()->timestamp - 7200, 'end_time' => null, 'hours' => 0, 'days' => 0, 'user_id' => $owner->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->op('calcTime', $owner->id);
        $lt = DB::table('live_times')->where('uid', $owner->id)->first();
        $this->assertNotNull($lt->end_time);
        $this->assertEquals(2, (float) $lt->hours);
        $this->assertSame(1, (int) DB::table('users')->where('id', $owner->id)->value('today_days'));
        $this->assertNull($this->op('calcTime', $a->id));
    }

    #[Group('needs:RoomPk')]
    public function test_go_microphone_hand_on_the_string_column_and_the_small_helpers(): void
    {
        $owner = User::factory()->create();
        $a = User::factory()->create();
        $room = $this->room($owner, ['microphone' => "0,{$a->id},0"]);
        $this->visitor($room, $a);
        $pk = DB::table('pks')->insertGetId(['room_id' => $room, 'status' => 1, 'start_at' => now(), 'end_at' => now()->addHour(), 'mics' => 'x', 'created_at' => now(), 'updated_at' => now()]);
        if (\Illuminate\Support\Facades\Schema::hasTable('time_logs')) DB::table('time_logs')->insert(['uid' => $owner->id, 'user_id' => $a->id, 'time' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame(0, $this->op('go_microphone_hand', $owner->id, User::factory()->create()->id));
        // measured: the seat string answers through the mic accessors, so a user named in the column changes nothing (0 rows, pk and timer untouched)
        $this->assertSame(0, $this->op('go_microphone_hand', $owner->id, $a->id));
        $this->assertSame("0,{$a->id},0", DB::table('rooms')->where('id', $room)->value('microphone'));
        $this->assertSame('x', DB::table('pks')->where('id', $pk)->value('mics'));
        if (\Illuminate\Support\Facades\Schema::hasTable('time_logs')) $this->assertSame(1, DB::table('time_logs')->where('user_id', $a->id)->count());

        DB::table('mics')->insert(['roomowner_id' => $owner->id, 'user_id' => $a->id, 'type' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(1, $this->op('delMicHand', $a->id));
        $this->assertSame(0, $this->op('delMicHand', $a->id));

    }
}
