<?php

namespace Modules\VoiceRooms\Tests\Feature;

use App\Helpers\UserCommon;
use Modules\VoiceRooms\Jobs\PushStreamDataJob;
use Modules\VoiceRooms\Jobs\SendRoomDataJob;
use Modules\Mall\Models\Ware;
use Modules\VoiceRooms\Entities\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use App\Events\UnreadCounterIndividual;
use Modules\RoomBoom\Jobs\NewRoomBoomRewardJob;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#101. A client's level-1 boom rewarded gift 17, a
 * gift that no longer exists. The job inserted it into user_gifts, the FK
 * refused, and the whole reveal died: 27 booms (08-30 → 09-14) where the room
 * saw the winners dialog and nobody received anything - not even the wares
 * ranked above and below the dead gift.
 */
class RoomBoomRewardMissingTargetTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Chat', 'Events', 'Mall', 'RoomBoom');

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the MySQL test database');
        }
        foreach (['rooms', 'room_booms', 'room_boom_levels', 'room_boom_rewards', 'room_boom_gifts', 'room_boom_winners',
                  'room_boom_top_contributors', 'total_room_gifts', 'user_gifts', 'gifts', 'wares', 'packs', 'users'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing");
            }
        }

        Cache::flush();
        Queue::fake();
        Bus::fake();
        // the medal is a row the reward job writes itself (the AchievementGranted event went with the custom medals): every event stays faked
        Event::fake();
    }

    private function missingGiftId(): int
    {
        return (int) DB::table('gifts')->max('id') + 1000;
    }

    private function ware(string $name): int
    {
        return DB::table('wares')->insertGetId([
            'type' => 6, 'get_type' => 1, 'name' => $name, 'price' => 35000, 'expire' => 7, 'enable' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * @param array<int,array{0:string,1:string|int}> $rewards [target_type, target] in priority order, quantity 1 each
     * @param array<int,int> $contributions user id => level-1 contribution
     * @return array{0:int,1:int} [boom id, room id]
     */
    private function endedBoom(array $rewards, array $contributions): array
    {
        $owner = User::factory()->create();
        $base = (array) DB::table('rooms')->first();
        unset($base['id']);
        $room = Room::create(array_merge($base, [
            'uid' => $owner->id, 'type' => 'audio', 'numid' => rand(111111, 999999), 'room_name' => 'QA-BOOM-' . uniqid(),
        ]));

        $levelId = DB::table('room_boom_levels')->insertGetId([
            'level' => 91, 'min_target' => 0, 'target' => 100, 'image_type' => 'svga', 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($rewards as $i => [$type, $target]) {
            DB::table('room_boom_rewards')->insert([
                'room_boom_level_id' => $levelId, 'target_type' => $type, 'target' => (string) $target,
                'priority' => $i + 1, 'quantity' => 1, 'expire_days' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $totalId = DB::table('total_room_gifts')->insertGetId([
            'room_id' => $room->id, 'current_total' => array_sum($contributions), 'cycle' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($contributions as $userId => $price) {
            DB::table('room_boom_gifts')->insert([
                'total_room_gift_id' => $totalId, 'user_id' => $userId, 'price' => $price, 'room_boom_level' => 91,
                'start_boom_ranking' => 1, 'cycle' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $boomId = DB::table('room_booms')->insertGetId([
            'total_room_gift_id' => $totalId, 'room_boom_level_id' => $levelId, 'started_at' => now()->subMinute(),
            'ended_at' => now(), 'cycle' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$boomId, $room->id];
    }

    private function packOf(int $userId, int $wareId): int
    {
        return DB::table('packs')->where('user_id', $userId)->where('target_id', $wareId)->where('receive_type', 'room-boom')->count();
    }

    /** A client's level 1, as configured: ware, dead gift, ware - and three contributors. */
    public function test_a_reward_whose_gift_no_longer_exists_does_not_sink_the_other_rewards(): void
    {
        $first = $this->ware('QA first ware');
        $third = $this->ware('QA third ware');
        [$a, $b, $c] = User::factory()->count(3)->create()->pluck('id')->all();
        [$boomId] = $this->endedBoom(
            [['ware', $first], ['gift', $this->missingGiftId()], ['ware', $third]],
            [$a => 300, $b => 200, $c => 100]
        );

        (new NewRoomBoomRewardJob($boomId, $a))->handle();

        $this->assertSame(1, $this->packOf($a, $first), 'the top contributor lost the ware ranked above the dead gift');
        $this->assertSame(1, $this->packOf($b, $third), 'the dead gift was not skipped for the next real reward');
        $this->assertSame(0, DB::table('user_gifts')->whereIn('user_id', [$a, $b, $c])->count());
        $this->assertSame(2, DB::table('room_boom_winners')->where('room_boom_id', $boomId)->count());
        $this->assertSame(3, DB::table('room_boom_top_contributors')->whereIn('user_id', [$a, $b, $c])->count());
        Queue::assertPushed(SendRoomDataJob::class, 1);
    }

    /**
     * A reward configured against a REAL, still-existing gift, but stored
     * with a zero-padded target ('017'): Gift::whereIn('id', ['017'])
     * matches gift 17 by MySQL's own numeric coercion and returns the clean
     * id '17', which then never matched the raw '017' in a strict string
     * compare. withoutMissingTargets() dropped it as "target missing" and
     * the admin-configured prize was never paid (measured 2026-09-24: 0 of
     * 1) - not because the gift was gone, but because of how the row itself
     * was formatted.
     */
    public function test_a_zero_padded_target_on_an_existing_gift_is_still_paid(): void
    {
        $giftId = DB::table('gifts')->insertGetId([
            'name' => 'qa-zeropad-target-gift-' . uniqid(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $a = User::factory()->create()->id;
        [$boomId] = $this->endedBoom([['gift', $giftId]], [$a => 300]);
        DB::table('room_boom_rewards')->where('target', (string) $giftId)->update(['target' => '0' . $giftId]);

        (new NewRoomBoomRewardJob($boomId, $a))->handle();

        $this->assertSame(
            1,
            DB::table('user_gifts')->where('gift_id', $giftId)->where('user_id', $a)->count(),
            'a reward on a gift that still exists must be paid regardless of how its target is formatted'
        );
    }

    /**
     * A ware reward configured against a REAL, still-existing ware, but stored
     * with a zero-padded target ('0765'): withoutMissingTargets() itself
     * normalizes '0765' against the ware id and keeps the reward, but the
     * PAYMENT side then keys wareNotifications/grantPendingWares by the RAW
     * '0765' string. PHP's array-key coercion only canonicalizes a string that
     * is already a canonical decimal integer, so '0765' stays a string key
     * that never matches the int(765) key Ware::whereIn(...)->keyBy('id')
     * produces - "Undefined array key" thrown INSIDE the payment transaction,
     * rolling back and paying nobody in the boom.
     */
    public function test_a_zero_padded_target_on_an_existing_ware_is_still_paid(): void
    {
        $wareId = $this->ware('QA zeropad target ware');
        $a = User::factory()->create()->id;
        [$boomId] = $this->endedBoom([['ware', $wareId]], [$a => 300]);
        DB::table('room_boom_rewards')->where('target', (string) $wareId)->update(['target' => '0' . $wareId]);

        (new NewRoomBoomRewardJob($boomId, $a))->handle();

        $this->assertSame(
            1,
            $this->packOf($a, $wareId),
            'a ware reward on a ware that still exists must be paid regardless of how its target is formatted'
        );
    }

    /**
     * A reward row whose target_type matches none of the four the job knows
     * about used to fall through every `if` in distributeBoomRewards() in
     * total silence: no reward, no error, no trace - exactly how 'achieve' vs
     * 'achievement' lived undetected for months. Now it is logged loudly, at
     * `error` (not `info`/`warning`, which LOG_LEVEL=error on production
     * discards), naming the item, the reward and the user.
     */
    public function test_an_unrecognized_reward_target_type_logs_an_error_instead_of_failing_silently(): void
    {
        Log::spy();
        $crown = $this->ware('QA crown');
        $a = User::factory()->create()->id;
        // Priority order: the unknown type is offered first, so if it is not
        // dropped up front it eats the one prize slot and the contributor
        // gets nothing real.
        [$boomId] = $this->endedBoom([['frame', 'QA-42'], ['ware', $crown]], [$a => 300]);
        $unknownRewardId = DB::table('room_boom_rewards')->where('target', 'QA-42')->value('id');

        (new NewRoomBoomRewardJob($boomId, $a))->handle();

        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(function (string $message, array $context) use ($unknownRewardId) {
                return $message === 'room_boom.reward_target_type_unknown'
                    && $context['target_type'] === 'frame'
                    && $context['target'] === 'QA-42'
                    && $context['room_boom_reward_id'] === $unknownRewardId;
            });
        $this->assertSame(
            1,
            $this->packOf($a, $crown),
            'the unknown type must not eat the prize slot the real ware reward should have gone to'
        );
    }

    /**
     * A coin reward used to be credited the moment it was assigned, before the
     * inserts that could still fail - so a failed reveal kept the coins and
     * lost the record of who won them. And a second run paid everyone again.
     */
    public function test_coins_are_credited_once_even_when_the_reveal_runs_twice(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->pluck('id')->all();
        DB::table('users')->whereIn('id', [$a, $b])->update(['coin_balance' => 1000]);
        [$boomId] = $this->endedBoom(
            [['coin', 1500], ['gift', $this->missingGiftId()]],
            [$a => 300, $b => 200]
        );

        (new NewRoomBoomRewardJob($boomId, $a))->handle();
        (new NewRoomBoomRewardJob($boomId, $a))->handle();

        $this->assertSame(2500, (int) DB::table('users')->where('id', $a)->value('coin_balance'));
        $this->assertSame(1000, (int) DB::table('users')->where('id', $b)->value('coin_balance'));
        $this->assertSame(1, DB::table('room_boom_winners')->where('room_boom_id', $boomId)->count());
        Queue::assertPushed(SendRoomDataJob::class, 1);
    }

    /**
     * voice-room/meow-live-backend#119. The winners rows committed first and the
     * wares were packed afterwards, in the notification loop. Anything that
     * threw in between (the chat frame push, an official message) left winners
     * with nothing in their bag - and since the winners rows are what marks a
     * boom as paid, every retry skipped them for good.
     */
    public function test_a_reveal_that_dies_after_commit_has_already_packed_every_ware(): void
    {
        $crown = $this->ware('QA crown');
        [$a, $b] = User::factory()->count(2)->create()->pluck('id')->all();
        [$boomId] = $this->endedBoom([['ware', $crown], ['ware', $crown]], [$a => 300, $b => 200]);

        $dyingAfterCommit = new class($boomId, $a) extends NewRoomBoomRewardJob {
            public function sendWinnersChatComment($levelNumber, $roomId): void
            {
                throw new \RuntimeException('stream push unavailable');
            }
        };

        try {
            $dyingAfterCommit->handle();
            $this->fail('the simulated failure did not surface');
        } catch (\RuntimeException $e) {
            $this->assertSame('stream push unavailable', $e->getMessage());
        }

        $this->assertSame(2, DB::table('room_boom_winners')->where('room_boom_id', $boomId)->count());
        $this->assertSame(1, $this->packOf($a, $crown), 'a recorded winner was left without the ware');
        $this->assertSame(1, $this->packOf($b, $crown), 'a recorded winner was left without the ware');

        (new NewRoomBoomRewardJob($boomId, $a))->handle();

        $this->assertSame(1, $this->packOf($a, $crown), 'the retry packed the ware a second time');
        $this->assertSame(1, $this->packOf($b, $crown), 'the retry packed the ware a second time');
        $this->assertSame(2, DB::table('room_boom_winners')->where('room_boom_id', $boomId)->count());
    }

    /** A failure inside the payment leaves no trace, and the retry pays each prize exactly once. */
    public function test_a_reveal_that_dies_mid_payment_pays_everything_once_on_retry(): void
    {
        $crown = $this->ware('QA crown');
        [$a, $b] = User::factory()->count(2)->create()->pluck('id')->all();
        DB::table('users')->whereIn('id', [$a, $b])->update(['coin_balance' => 1000]);
        [$boomId] = $this->endedBoom([['ware', $crown], ['coin', 700]], [$a => 300, $b => 200]);

        $dyingBeforeCommit = new class($boomId, $a) extends NewRoomBoomRewardJob {
            protected function storeWinners($boom): void
            {
                parent::storeWinners($boom);
                throw new \RuntimeException('lock wait timeout');
            }
        };

        try {
            $dyingBeforeCommit->handle();
            $this->fail('the simulated failure did not surface');
        } catch (\RuntimeException $e) {
            $this->assertSame('lock wait timeout', $e->getMessage());
        }

        $this->assertSame(0, DB::table('room_boom_winners')->where('room_boom_id', $boomId)->count());
        $this->assertSame(0, DB::table('room_boom_top_contributors')->whereIn('user_id', [$a, $b])->count());
        $this->assertSame(0, $this->packOf($a, $crown));
        $this->assertSame(1000, (int) DB::table('users')->where('id', $b)->value('coin_balance'));
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $b)->where('type', 'room_boom')->count());
        Queue::assertNotPushed(SendRoomDataJob::class);

        (new NewRoomBoomRewardJob($boomId, $a))->handle();
        (new NewRoomBoomRewardJob($boomId, $a))->handle();

        $this->assertSame(1, $this->packOf($a, $crown));
        $this->assertSame(1700, (int) DB::table('users')->where('id', $b)->value('coin_balance'));
        $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $b)->where('type', 'room_boom')->count());
        $this->assertSame(2, DB::table('room_boom_winners')->where('room_boom_id', $boomId)->count());
        $this->assertSame(2, DB::table('room_boom_top_contributors')->whereIn('user_id', [$a, $b])->count());
        Queue::assertPushed(SendRoomDataJob::class, 1);
    }

    /**
     * A top contributor who deleted the account is not loaded with the other
     * users, so they were recorded as a winner, used up the prize, and packed
     * nothing. The prize goes to the next person instead.
     */
    public function test_a_deleted_contributor_is_not_recorded_as_a_winner_and_does_not_use_up_a_prize(): void
    {
        $crown = $this->ware('QA crown');
        [$gone, $next] = User::factory()->count(2)->create()->pluck('id')->all();
        [$boomId] = $this->endedBoom([['ware', $crown]], [$gone => 300, $next => 200]);
        User::whereKey($gone)->delete();

        (new NewRoomBoomRewardJob($boomId, $next))->handle();

        $this->assertSame([$next], DB::table('room_boom_winners')->where('room_boom_id', $boomId)->pluck('user_id')->map(fn($id) => (int) $id)->all());
        $this->assertSame(1, $this->packOf($next, $crown));
    }

    /**
     * The unread-counter ping is a synchronous broadcast. Fired inside the
     * reveal's transaction it held the boom and users row locks for a network
     * round trip, and announced a ware that a rollback could still take back.
     */
    public function test_the_ware_counter_ping_waits_for_the_commit(): void
    {
        $user = User::factory()->create();
        $ware = Ware::find($this->ware('QA crown'));

        DB::transaction(function () use ($user, $ware) {
            \App\Support\FeatureCalls::call('wares.grant', false, (int) $user->id, (int) $ware->id, 1, null, 'room-boom');
            Event::assertNotDispatched(UnreadCounterIndividual::class);
        });

        Event::assertDispatched(UnreadCounterIndividual::class, 1);
    }

    public function test_a_failed_reveal_is_retried(): void
    {
        $this->assertSame(3, (new NewRoomBoomRewardJob(1, 1))->tries);
    }

    /**
     * A retry that lands minutes after the explosion still pays, but it does
     * not replay the explosion and the winners chat line in a room that has
     * long moved on.
     */
    public function test_a_late_retry_pays_without_replaying_the_explosion(): void
    {
        $crown = $this->ware('QA crown');
        $a = User::factory()->create()->id;
        [$boomId] = $this->endedBoom([['ware', $crown]], [$a => 300]);
        DB::table('room_booms')->where('id', $boomId)->update(['ended_at' => now()->subMinutes(10)]);

        (new NewRoomBoomRewardJob($boomId, $a))->handle();

        $this->assertSame(1, $this->packOf($a, $crown));
        Queue::assertNotPushed(SendRoomDataJob::class);
        Queue::assertNotPushed(PushStreamDataJob::class);
    }

    /** A boom with no prize writes no winners, so its ranking has to mark it as done. */
    public function test_a_boom_without_prizes_records_its_ranking_once(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->pluck('id')->all();
        [$boomId] = $this->endedBoom([], [$a => 300, $b => 200]);

        (new NewRoomBoomRewardJob($boomId, $a))->handle();
        (new NewRoomBoomRewardJob($boomId, $a))->handle();

        $this->assertSame(2, DB::table('room_boom_top_contributors')->whereIn('user_id', [$a, $b])->count());
    }

    /** total_room_gifts has no foreign key to rooms: a deleted room still owes its top contributors. */
    public function test_a_boom_whose_room_was_deleted_still_pays_its_contributors(): void
    {
        $crown = $this->ware('QA crown');
        $a = User::factory()->create()->id;
        [$boomId, $roomId] = $this->endedBoom([['ware', $crown]], [$a => 300]);
        DB::table('rooms')->where('id', $roomId)->delete();

        (new NewRoomBoomRewardJob($boomId, $a))->handle();

        $this->assertSame(1, $this->packOf($a, $crown));
        $this->assertSame(1, DB::table('room_boom_winners')->where('room_boom_id', $boomId)->count());
    }

    /** The database itself refuses a second prize row for the same person in the same boom. */
    public function test_one_boom_cannot_record_the_same_winner_twice(): void
    {
        $crown = $this->ware('QA crown');
        $a = User::factory()->create()->id;
        [$boomId] = $this->endedBoom([['ware', $crown]], [$a => 300]);
        $rewardId = DB::table('room_boom_rewards')->where('target', (string) $crown)->value('id');

        $row = ['room_boom_reward_id' => $rewardId, 'room_boom_id' => $boomId, 'user_id' => $a, 'created_at' => now(), 'updated_at' => now()];
        DB::table('room_boom_winners')->insert($row);

        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('room_boom_winners')->insert($row);
    }
}
