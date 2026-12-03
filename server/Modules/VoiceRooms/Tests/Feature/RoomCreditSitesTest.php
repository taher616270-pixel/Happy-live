<?php

namespace Modules\VoiceRooms\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Enum\UserCoinLogType;
use Tests\TestCase;

/**
 * #638 phase 1d, the credit sites that live in the rooms features: the room boom coins and the room target reward are credited through
 * CoinCredit on the live balance. They left the wallet's credit-site test when the lucky box stopped naming rooms; the rooms keep them.
 */
class RoomCreditSitesTest extends TestCase
{
    use DatabaseTransactions;

    private function user(?int $coinBalance): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'i638d-' . uniqid(), 'uid' => 'I638D' . random_int(100000, 999999), 'coin_balance' => $coinBalance, 'new_gift' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::findOrFail($id);
    }

    private function row(User|int $u): object
    {
        return DB::table('users')->where('id', $u instanceof User ? $u->id : $u)->first();
    }

    private function ledger(User $u, string $type)
    {
        return DB::table('user_coin_logs')->where('user_id', $u->id)->where('type', $type)->get();
    }

    /** the balance, the gift badge, the cache and ONE ledger line whose "before" is the live balance */
    private function assertCredited(User $u, string $type, int $before, int $coins): void
    {
        $this->assertEquals($before + $coins, $this->row($u)->coin_balance, 'the credit did not land on the live balance');
        $this->assertEquals(1, $this->row($u)->new_gift);
        $this->assertNull(Cache::get("data_user_{$u->id}"), 'the cached user payload survived');
        $lines = $this->ledger($u, $type);
        $this->assertCount(1, $lines);
        $this->assertEquals($coins, $lines[0]->amount);
        $this->assertEquals($before, $lines[0]->amount_before, 'the ledger "before" must be the live balance the credit landed on');
    }

    /** a balance that was spent down after the model was loaded, and a stale cache entry */
    private function staleUser(): User
    {
        $u = $this->user(1000);
        Cache::put("data_user_{$u->id}", 'stale', 600);
        DB::table('users')->where('id', $u->id)->decrement('coin_balance', 900);

        return $u;
    }

    private function room(User $owner): int
    {
        $base = (array) DB::table('rooms')->first();
        unset($base['id']);

        return \Modules\VoiceRooms\Entities\Room::create(array_merge($base, [
            'uid' => $owner->id, 'type' => 'audio', 'numid' => rand(111111, 999999), 'room_name' => 'T638D-' . uniqid(),
            'room_admin' => '', 'target_lifetime_diamonds' => 0,
        ]))->id;
    }

    private function nullUser(): User
    {
        $u = $this->user(null);
        Cache::put("data_user_{$u->id}", 'stale', 600);

        return $u;
    }

    public function test_room_boom_coins_reach_a_null_balance_and_land_on_the_live_one(): void
    {
        $stale = $this->staleUser();
        $null = $this->nullUser();
        $job = (new \ReflectionClass(\Modules\RoomBoom\Jobs\NewRoomBoomRewardJob::class))->newInstanceWithoutConstructor();
        $p = new \ReflectionProperty($job, 'pendingCoins');
        $p->setAccessible(true);
        $p->setValue($job, [$stale->id => 30, $null->id => 45, 987654321 => 10, $this->user(1)->id => 0]);
        $m = new \ReflectionMethod($job, 'creditPendingCoins');
        $m->setAccessible(true);

        DB::transaction(fn () => $m->invoke($job));

        $this->assertCredited($stale, 'room_boom', 100, 30);
        $this->assertCredited($null, 'room_boom', 0, 45);
    }

    public function test_claiming_a_room_target_reward_lands_on_the_live_balance(): void
    {
        $owner = $this->staleUser();
        $base = (array) DB::table('rooms')->first();
        unset($base['id']);
        $room = \Modules\VoiceRooms\Entities\Room::create(array_merge($base, [
            'uid' => $owner->id, 'type' => 'audio', 'numid' => rand(111111, 999999), 'room_name' => 'T638D-' . uniqid(),
            'room_admin' => '', 'target_lifetime_diamonds' => 0,
        ]));
        $tier = \Modules\RoomTarget\Entities\RoomTargetTier::create(['diamonds' => 10, 'reward_amount' => 40]);
        $cycle = \Modules\RoomTarget\Entities\RoomTargetCycle::create([
            'room_id' => $room->id, 'period_type' => 'daily', 'cycle_start_at' => now()->startOfDay(), 'cycle_end_at' => now()->endOfDay(),
            'start_diamonds' => 0, 'tier_id' => $tier->id, 'achieved_at' => now(),
        ]);
        $reward = DB::table('room_target_rewards')->insertGetId([
            'room_id' => $room->id, 'cycle_id' => $cycle->id, 'tier_id' => $tier->id, 'user_id' => $owner->id, 'role' => 'owner',
            'amount' => 40, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $result = app(\Modules\RoomTarget\Domain\Services\RoomTargetService::class)->claim($reward, $owner->id);

        $this->assertSame(200, $result['status'], json_encode($result));
        $this->assertCredited($owner, 'room_target', 100, 40);
    }
}
