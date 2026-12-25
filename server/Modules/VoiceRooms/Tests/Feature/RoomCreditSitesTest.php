<?php

namespace Modules\VoiceRooms\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Enum\UserCoinLogType;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The credit sites that live in the rooms features: the room boom coins and the room target reward are credited through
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

    #[Group('needs:RoomBoom')]
    public function test_room_boom_coins_reach_a_null_balance_and_land_on_the_live_one(): void
    {
        Cache::flush();
        Bus::fake(); // the frames of the room and the countdown job
        DB::table('settings')->updateOrInsert(['key' => 'room_boom'], ['value' => '1']);
        DB::table('settings')->updateOrInsert(['key' => 'enable_room_boom'], ['value' => '1']);
        foreach (['room_boom_winners', 'room_booms', 'room_boom_rewards', 'room_boom_levels'] as $table) {
            DB::table($table)->delete();
        }

        $stale = $this->staleUser();
        $null = $this->nullUser();
        $room = \Modules\VoiceRooms\Entities\Room::findOrFail($this->room($this->user(1)));
        DB::table('room_visitors')->insert(['room_id' => $room->id, 'user_id' => $null->id, 'created_at' => now(), 'updated_at' => now()]);
        $level = \Modules\RoomBoom\Entities\RoomBoomLevel::create(['level' => 1, 'min_target' => 0, 'target' => 100, 'image_type' => 'svga']);
        foreach ([30, 45] as $i => $coins) {
            \Modules\RoomBoom\Entities\RoomBoomReward::create([
                'room_boom_level_id' => $level->id, 'target' => (string) $coins, 'target_type' => 'coin', 'priority' => $i + 1, 'quantity' => 1, 'expire_days' => 0,
            ]);
        }

        // the sender fills the level and wins the first prize; the second goes to the one visitor in the room
        (new \Modules\RoomBoom\Services\NewRoomBoomGiftService())->sendGift($room, 120, $stale->id);
        $boom = \Modules\RoomBoom\Entities\RoomBoom::where('room_boom_level_id', $level->id)->whereNotNull('ended_at')->firstOrFail();
        foreach ([$stale, $null] as $winner) {
            Cache::put("data_user_{$winner->id}", 'stale', 600);
        }
        (new \Modules\RoomBoom\Jobs\NewRoomBoomRewardJob($boom->id, $stale->id))->handle();

        $this->assertCredited($stale, 'room_boom', 100, 30);
        $this->assertCredited($null, 'room_boom', 0, 45);
    }

    #[Group('needs:RoomTarget')]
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
