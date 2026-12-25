<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Support\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\VoiceRooms\Jobs\PayRoomLevelRewards;
use Modules\VoiceRooms\Services\LevelRewards\LegacyLevelsRoomRewards;
use Modules\VoiceRooms\Services\LevelRewards\RoomLevelRewardNotifier;
use Modules\VoiceRooms\Services\LevelRewards\RoomLevelRewardOnce;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * The room level rewards are the rooms' (the levels dropped their listener of rooms.level_up that day and nobody paid since):
 * a room reaching a level pays its owner the rewards of the room interval that covers it, the same amounts as the levels paid, and once.
 * These are the levels' RoomLevelUpPaysTheRoomRewardsTest and TwoRoomLevelUpsPayOnceTest (removed from them), brought with the rewards.
 */
final class RoomLevelRewardsArePaidOnceTest extends TestCase
{
    use DatabaseTransactions;

    private const WINNERS = 'f_voice_rooms__level_winners';

    private int $intervalId;

    protected function setUp(): void
    {
        parent::setUp();
        RoomLevelRewardOnce::$waitSeconds = 1;
        DB::table(self::WINNERS)->delete();
        DB::table('f_voice_rooms__level_rewards')->delete();
        DB::table('f_voice_rooms__level_intervals')->delete();
        $this->intervalId = (int) DB::table('f_voice_rooms__level_intervals')->insertGetId(['name' => 'rooms 5-10', 'min' => 5, 'max' => 10, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('f_voice_rooms__level_rewards')->insert(['interval_id' => $this->intervalId, 'type' => 'coins', 'target' => '25', 'expire' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        RoomLevelRewardOnce::$waitSeconds = 60;
        parent::tearDown();
    }

    private function owner(): User
    {
        return User::factory()->create(['coin_balance' => 1000]);
    }

    private function coins(User $owner): float
    {
        return (float) DB::table('users')->where('id', $owner->id)->value('coin_balance');
    }

    /** @return list<PayRoomLevelRewards> */
    private function queued(): array
    {
        return array_map(fn (array $pushed) => $pushed['job'], Queue::pushedJobs()[PayRoomLevelRewards::class] ?? []);
    }

    public function test_the_rooms_listen_to_their_own_level_up(): void
    {
        $this->assertTrue(\Illuminate\Support\Facades\Event::hasListeners('rooms.level_up'));
    }

    public function test_a_room_reaching_a_level_pays_its_owner_the_coins_of_the_interval(): void
    {
        $owner = $this->owner();
        $this->mock(RoomLevelRewardNotifier::class)->shouldReceive('roomLevel')->once()->with((int) $owner->id, 6, 'coins');
        Queue::fake();

        event('rooms.level_up', [11, (int) $owner->id, 6]);

        Queue::assertPushedOn(PayRoomLevelRewards::QUEUE, PayRoomLevelRewards::class);
        Queue::assertPushed(PayRoomLevelRewards::class, 1);
        foreach ($this->queued() as $job) {
            $job->handle();
        }

        $this->assertSame(1025.0, $this->coins($owner), 'the 25 coins of the interval, as the levels paid them');
        $this->assertSame(1, DB::table(self::WINNERS)->where('user_id', $owner->id)->where('interval_id', $this->intervalId)->where('user_level', 6)->where('type', 'coins')->count());
    }

    public function test_two_level_ups_before_any_job_pay_the_owner_once(): void
    {
        $owner = $this->owner();
        $this->mock(RoomLevelRewardNotifier::class)->shouldReceive('roomLevel')->once();
        Queue::fake();

        event('rooms.level_up', [11, (int) $owner->id, 6]);
        event('rooms.level_up', [11, (int) $owner->id, 6]);
        Queue::assertPushed(PayRoomLevelRewards::class, 2);
        foreach ($this->queued() as $job) {
            $job->handle();
        }

        $this->assertSame(1, DB::table(self::WINNERS)->where('user_id', $owner->id)->where('interval_id', $this->intervalId)->count(), 'one winner row');
        $this->assertSame(1025.0, $this->coins($owner), 'the 25 coins once');
    }

    public function test_a_job_that_runs_again_after_it_paid_pays_nothing(): void
    {
        $owner = $this->owner();
        $this->mock(RoomLevelRewardNotifier::class)->shouldReceive('roomLevel')->once();
        $job = new PayRoomLevelRewards((int) $owner->id, 7);

        $job->handle();
        $job->handle();

        $this->assertSame(1025.0, $this->coins($owner));
    }

    public function test_a_later_level_of_the_same_interval_pays_nothing_more(): void
    {
        $owner = $this->owner();
        $this->mock(RoomLevelRewardNotifier::class)->shouldReceive('roomLevel')->once();
        (new PayRoomLevelRewards((int) $owner->id, 6))->handle();
        Queue::fake();

        event('rooms.level_up', [11, (int) $owner->id, 7]);

        Queue::assertNotPushed(PayRoomLevelRewards::class);
        $this->assertSame(1025.0, $this->coins($owner));
    }

    public function test_an_interval_the_admin_widened_after_the_owner_won_it_is_not_paid_again(): void
    {
        // One owner is never paid the same interval twice, even when the panel changed its bounds after he won it
        $owner = $this->owner();
        $this->mock(RoomLevelRewardNotifier::class)->shouldReceive('roomLevel')->once();
        (new PayRoomLevelRewards((int) $owner->id, 6))->handle();
        DB::table('f_voice_rooms__level_intervals')->where('id', $this->intervalId)->update(['max' => 12]);
        Queue::fake();

        event('rooms.level_up', [11, (int) $owner->id, 11]);
        foreach ($this->queued() as $job) {
            $job->handle();
        }
        (new PayRoomLevelRewards((int) $owner->id, 11))->handle();   // a job queued whatever the listener read

        $this->assertSame(1025.0, $this->coins($owner), 'the 25 coins of the interval once');
        $this->assertSame(1, DB::table(self::WINNERS)->where('user_id', $owner->id)->where('interval_id', $this->intervalId)->count(), 'one winner row for the interval');
    }

    public function test_a_level_two_intervals_cover_pays_the_narrowest_of_them_as_the_levels_do(): void
    {
        // The rooms pick the interval the levels pick (the narrowest that covers the level, the oldest of equals)
        $owner = $this->owner();
        $narrow = (int) DB::table('f_voice_rooms__level_intervals')->insertGetId(['name' => 'rooms 6-8', 'min' => 6, 'max' => 8, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('f_voice_rooms__level_rewards')->insert(['interval_id' => $narrow, 'type' => 'coins', 'target' => '40', 'expire' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $this->mock(RoomLevelRewardNotifier::class)->shouldReceive('roomLevel')->once();

        (new PayRoomLevelRewards((int) $owner->id, 7))->handle();

        $this->assertSame(1040.0, $this->coins($owner), 'the 40 coins of 6-8, not the 25 of 5-10');
        $this->assertSame([$narrow], DB::table(self::WINNERS)->where('user_id', $owner->id)->pluck('interval_id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_of_two_covering_intervals_of_the_same_width_the_oldest_is_paid(): void
    {
        $owner = $this->owner();
        $same = (int) DB::table('f_voice_rooms__level_intervals')->insertGetId(['name' => 'rooms 5-10 again', 'min' => 5, 'max' => 10, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('f_voice_rooms__level_rewards')->insert(['interval_id' => $same, 'type' => 'coins', 'target' => '40', 'expire' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $this->mock(RoomLevelRewardNotifier::class)->shouldReceive('roomLevel')->once();

        (new PayRoomLevelRewards((int) $owner->id, 7))->handle();

        $this->assertSame(1025.0, $this->coins($owner));
        $this->assertSame([$this->intervalId], DB::table(self::WINNERS)->where('user_id', $owner->id)->pluck('interval_id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_an_achievement_reward_is_granted_for_its_days_from_now(): void
    {
        // Expire of an achievement is a number of days (the panel asks a number); it was read as a date
        $owner = $this->owner();
        DB::table('f_voice_rooms__level_rewards')->where('interval_id', $this->intervalId)->delete();
        DB::table('f_voice_rooms__level_rewards')->insert(['interval_id' => $this->intervalId, 'type' => 'achievement', 'target' => '9', 'expire' => 30, 'created_at' => now(), 'updated_at' => now()]);
        $this->mock(RoomLevelRewardNotifier::class)->shouldReceive('roomLevel')->once();
        Carbon::setTestNow('2026-12-13 10:00:00');
        $calls = new \ReflectionProperty(FeatureCalls::class, 'calls');
        $before = $calls->getValue();
        $granted = [];
        FeatureCalls::register('medals.grant', 'rooms', function (...$args) use (&$granted) {
            $granted[] = $args;
        });

        try {
            (new PayRoomLevelRewards((int) $owner->id, 6))->handle();
        } finally {
            $calls->setValue(null, $before);
            Carbon::setTestNow();
        }

        $this->assertSame([[(int) $owner->id, 9, 'level', '2027-01-12 10:00:00']], $granted, 'the medal for 30 days from now');
        $this->assertSame(1, DB::table(self::WINNERS)->where('user_id', $owner->id)->where('type', 'achievement')->count());
    }

    public function test_a_level_no_interval_covers_pays_nothing_and_writes_nothing(): void
    {
        $owner = $this->owner();
        $this->mock(RoomLevelRewardNotifier::class)->shouldNotReceive('roomLevel');

        (new PayRoomLevelRewards((int) $owner->id, 11))->handle();

        $this->assertSame(1000.0, $this->coins($owner));
        $this->assertSame(0, DB::table(self::WINNERS)->where('user_id', $owner->id)->count());
    }

    public function test_a_win_of_another_owner_or_another_interval_does_not_block_the_reward(): void
    {
        $owner = $this->owner();
        $other = (int) DB::table('f_voice_rooms__level_intervals')->insertGetId(['name' => 'rooms 11-20', 'min' => 11, 'max' => 20, 'created_at' => now(), 'updated_at' => now()]);
        DB::table(self::WINNERS)->insert([
            ['user_id' => $owner->id, 'reward_id' => 0, 'user_level' => 11, 'min' => 11, 'max' => 20, 'type' => 'coins', 'interval_id' => $other, 'created_at' => now(), 'updated_at' => now()],
            ['user_id' => $owner->id + 1, 'reward_id' => 0, 'user_level' => 5, 'min' => 5, 'max' => 10, 'type' => 'coins', 'interval_id' => $this->intervalId, 'created_at' => now(), 'updated_at' => now()],
        ]);
        Queue::fake();

        event('rooms.level_up', [11, (int) $owner->id, 6]);

        Queue::assertPushed(PayRoomLevelRewards::class, 1);
    }

    public function test_a_server_whose_levels_still_pay_the_room_rewards_is_left_to_them(): void
    {
        $owner = $this->owner();
        $this->mock(LegacyLevelsRoomRewards::class)->shouldReceive('levelsStillPay')->andReturnTrue();
        Queue::fake();

        event('rooms.level_up', [11, (int) $owner->id, 6]);

        Queue::assertNotPushed(PayRoomLevelRewards::class);
        $this->assertSame(1000.0, $this->coins($owner));
    }

    #[Group('needs:Levels')]
    public function test_an_owner_the_levels_already_paid_for_the_interval_is_not_paid_again(): void
    {
        $owner = $this->owner();
        $legacy = (int) DB::table('level_intervals')->insertGetId(['name' => 'rooms 5-10', 'min' => 5, 'max' => 10, 'type' => 3, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('f_voice_rooms__level_intervals')->where('id', $this->intervalId)->update(['legacy_id' => $legacy]);
        DB::table('winner_level_intervals')->insert(['user_id' => $owner->id, 'reward_level_interval_id' => 0, 'user_level' => 5, 'min' => 5, 'max' => 10, 'type' => 'coins', 'level_interval_id' => $legacy, 'created_at' => now(), 'updated_at' => now()]);
        $this->mock(RoomLevelRewardNotifier::class)->shouldNotReceive('roomLevel');
        Queue::fake();

        event('rooms.level_up', [11, (int) $owner->id, 6]);
        (new PayRoomLevelRewards((int) $owner->id, 6))->handle();   // a job queued before the levels' row was written

        Queue::assertNotPushed(PayRoomLevelRewards::class);
        $this->assertSame(1000.0, $this->coins($owner));
        $this->assertSame(0, DB::table(self::WINNERS)->where('user_id', $owner->id)->count());
    }

    #[Group('needs:Levels')]
    public function test_the_levels_room_intervals_come_to_the_rooms_with_the_same_amounts_and_their_winners_once(): void
    {
        $paidBefore = $this->owner();
        $legacy = (int) DB::table('level_intervals')->insertGetId(['name' => 'rooms 21-30', 'min' => 21, 'max' => 30, 'type' => 3, 'created_at' => now(), 'updated_at' => now()]);
        $sender = (int) DB::table('level_intervals')->insertGetId(['name' => 'senders 21-30', 'min' => 21, 'max' => 30, 'type' => 2, 'created_at' => now(), 'updated_at' => now()]);
        $reward = (int) DB::table('reward_level_intervals')->insertGetId(['level_interval_id' => $legacy, 'type' => 'coins', 'target' => '40', 'expire' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('reward_level_intervals')->insert(['level_interval_id' => $sender, 'type' => 'coins', 'target' => '999', 'expire' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('winner_level_intervals')->insert(['user_id' => $paidBefore->id, 'reward_level_interval_id' => $reward, 'user_level' => 22, 'min' => 21, 'max' => 30, 'type' => 'coins', 'level_interval_id' => $legacy, 'created_at' => now(), 'updated_at' => now()]);
        // a reward the levels deleted after it was won: its old id is also the id of another reward in the rooms' table
        $gone = (int) DB::table('reward_level_intervals')->insertGetId(['level_interval_id' => $legacy, 'type' => 'vip', 'target' => '3', 'expire' => 7, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('reward_level_intervals')->where('id', $gone)->delete();
        if (! DB::table('f_voice_rooms__level_rewards')->where('id', $gone)->exists()) {
            DB::table('f_voice_rooms__level_rewards')->insert(['id' => $gone, 'interval_id' => $this->intervalId, 'type' => 'coins', 'target' => '25', 'expire' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }
        $wonGone = User::factory()->create();
        DB::table('winner_level_intervals')->insert(['user_id' => $wonGone->id, 'reward_level_interval_id' => $gone, 'user_level' => 23, 'min' => 21, 'max' => 30, 'type' => 'vip', 'level_interval_id' => $legacy, 'created_at' => now(), 'updated_at' => now()]);

        $migration = require module_path('VoiceRooms', 'Database/Migrations/2026_12_12_200000_bring_the_room_level_rewards_to_the_rooms.php');
        $migration->up();
        $migration->up();   // a second run brings nothing twice

        $brought = DB::table('f_voice_rooms__level_intervals')->where('legacy_id', $legacy)->get();
        $this->assertCount(1, $brought);
        $this->assertSame([21, 30], [(int) $brought[0]->min, (int) $brought[0]->max]);
        $this->assertSame(0, DB::table('f_voice_rooms__level_intervals')->where('legacy_id', $sender)->count(), 'only the room ladder (type 3) is the rooms\'');
        $rewards = DB::table('f_voice_rooms__level_rewards')->where('interval_id', $brought[0]->id)->get();
        $this->assertCount(1, $rewards);
        $this->assertSame(['coins', '40', $reward], [$rewards[0]->type, (string) $rewards[0]->target, (int) $rewards[0]->legacy_id]);
        $this->assertSame(1, DB::table(self::WINNERS)->where('user_id', $paidBefore->id)->where('interval_id', $brought[0]->id)->count());

        // the winner points at the same reward he won (the rooms' copy of it), never at the levels' id
        $won = DB::table(self::WINNERS)->where('user_id', $paidBefore->id)->value('reward_id');
        $this->assertSame((int) $rewards[0]->id, (int) $won);
        $this->assertSame(['coins', '40'], [(string) DB::table('f_voice_rooms__level_rewards')->where('id', $won)->value('type'), (string) DB::table('f_voice_rooms__level_rewards')->where('id', $won)->value('target')]);
        // the winner of the deleted reward is brought (his interval stays taken) but tied to no reward, not to the other reward that has the old id
        $orphan = DB::table(self::WINNERS)->where('user_id', $wonGone->id)->where('interval_id', $brought[0]->id)->get();
        $this->assertCount(1, $orphan);
        $this->assertNull($orphan[0]->reward_id);

        // the owner the levels paid is not paid again; a new owner is paid the same 40 coins the levels paid
        $this->mock(RoomLevelRewardNotifier::class)->shouldReceive('roomLevel')->once();
        $newOwner = $this->owner();
        (new PayRoomLevelRewards((int) $paidBefore->id, 25))->handle();
        (new PayRoomLevelRewards((int) $newOwner->id, 25))->handle();
        $this->assertSame(1000.0, $this->coins($paidBefore));
        $this->assertSame(1040.0, $this->coins($newOwner));
    }
}
