<?php

namespace Modules\Mall\Tests\Feature\Regression;

use App\Helpers\UserCommon;
use Modules\Mall\Models\Pack;
use App\Models\User;
use Modules\Mall\Models\Ware;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * #465: handing the same product to the same user as a reward again wrote a NEW pack row each time (addWareToUser
 * read the existing pack and never used it). Now the grant adds to the pack the user holds, the way a purchase does
 * (MallService::updatePack): an unstarted pack gets more days, a running one a later end, a permanent one is left
 * alone, an expired one is replaced. Special IDs and the CP seats card keep their own rules.
 */
class RewardGrantExtendsTheExistingPackTest extends TestCase
{
    use DatabaseTransactions;

    private function user(): User
    {
        $id = DB::table('users')->insertGetId(['name' => 'QA465', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return User::findOrFail($id);
    }

    private function ware(int $type = 5, int $days = 30): Ware
    {
        $id = DB::table('wares')->insertGetId([
            'name' => 'QA-465-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type, 'get_type' => 4,
            'price' => 100, 'expire' => $days, 'num' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Ware::findOrFail($id);
    }

    private function packs(User $user, Ware $ware)
    {
        return Pack::query()->where('user_id', $user->id)->where('target_id', $ware->id)->get();
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
    }

    public function test_the_same_reward_twice_is_one_pack_with_both_durations(): void
    {
        $user = $this->user();
        $ware = $this->ware();

        $this->assertTrue(app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $ware, 30, null, 'reward', 0));
        $this->assertTrue(app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $ware, 30, null, 'reward', 0));

        $packs = $this->packs($user, $ware);
        $this->assertCount(1, $packs, 'a second reward wrote a second pack row');
        $this->assertSame(60, (int) $packs->first()->days);
        $this->assertSame(2, (int) $packs->first()->num);
        $this->assertNull($packs->first()->expire, 'an unstarted pack stays unstarted: its clock starts on first use');
    }

    public function test_a_running_pack_ends_later_by_the_days_of_the_reward(): void
    {
        $user = $this->user();
        $ware = $this->ware();
        $end = time() + 10 * 86400;
        $packId = DB::table('packs')->insertGetId(['user_id' => $user->id, 'type' => 5, 'get_type' => 4, 'target_id' => $ware->id, 'num' => 1, 'days' => 30, 'expire' => $end, 'is_used' => 1, 'using' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertTrue(app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $ware, 7, null, 'reward', 0));

        $this->assertCount(1, $this->packs($user, $ware));
        $this->assertSame($end + 7 * 86400, (int) Pack::find($packId)->expire, 'the new end is the old end plus the reward days, not now plus them');
        $this->assertSame(2, (int) Pack::find($packId)->num);
    }

    public function test_a_permanent_pack_is_left_alone_and_the_grant_is_skipped(): void
    {
        $user = $this->user();
        $ware = $this->ware();
        $packId = DB::table('packs')->insertGetId(['user_id' => $user->id, 'type' => 5, 'get_type' => 4, 'target_id' => $ware->id, 'num' => 1, 'days' => 0, 'expire' => 0, 'is_used' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertFalse(app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $ware, 30, null, 'reward', 0));

        $this->assertCount(1, $this->packs($user, $ware));
        $this->assertSame(0, (int) Pack::find($packId)->expire);
    }

    public function test_an_expired_pack_is_replaced_not_stacked(): void
    {
        $user = $this->user();
        $ware = $this->ware();
        DB::table('packs')->insert(['user_id' => $user->id, 'type' => 5, 'get_type' => 4, 'target_id' => $ware->id, 'num' => 1, 'days' => 30, 'expire' => time() - 86400, 'is_used' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertTrue(app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $ware, 30, null, 'reward', 0));

        $live = $this->packs($user, $ware);
        $this->assertCount(1, $live, 'the expired pack and the new one both exist');
        $this->assertSame(30, (int) $live->first()->days);
        $this->assertNull($live->first()->expire);
    }

    public function test_a_reward_that_would_pass_the_ceiling_is_skipped_and_changes_nothing(): void
    {
        $user = $this->user();
        $ware = $this->ware();
        $packId = DB::table('packs')->insertGetId(['user_id' => $user->id, 'type' => 5, 'get_type' => 4, 'target_id' => $ware->id, 'num' => 1, 'days' => \App\Support\DayCount::maxDays() - 50, 'expire' => null, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertFalse(app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $ware, 100, null, 'reward', 0));

        $this->assertSame(\App\Support\DayCount::maxDays() - 50, (int) Pack::find($packId)->days);
        $this->assertCount(1, $this->packs($user, $ware));
    }

    public function test_a_reward_that_would_push_a_running_pack_past_the_ceiling_is_skipped_and_changes_nothing(): void
    {
        $user = $this->user();
        $ware = $this->ware();
        $end = \App\Support\DayCount::horizon() - 5 * 86400;   // five days under the ceiling
        $packId = DB::table('packs')->insertGetId(['user_id' => $user->id, 'type' => 5, 'get_type' => 4, 'target_id' => $ware->id, 'num' => 1, 'days' => 30, 'expire' => $end, 'is_used' => 1, 'using' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertFalse(app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $ware, 30, null, 'reward', 0), 'a 30-day reward on a pack 5 days from the ceiling was granted');

        $this->assertSame($end, (int) Pack::find($packId)->expire);
        $this->assertSame(1, (int) Pack::find($packId)->num);
        $this->assertCount(1, $this->packs($user, $ware));

        // and a reward that fits is still added
        $this->assertTrue(app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $ware, 3, null, 'reward', 0));
        $this->assertSame($end + 3 * 86400, (int) Pack::find($packId)->expire);
    }

    public function test_two_different_products_are_two_packs(): void
    {
        $user = $this->user();
        $a = $this->ware();
        $b = $this->ware();

        app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $a, 30, null, 'reward', 0);
        app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $b, 30, null, 'reward', 0);

        $this->assertCount(1, $this->packs($user, $a));
        $this->assertCount(1, $this->packs($user, $b));
    }

    public function test_another_users_pack_of_the_same_product_is_never_touched(): void
    {
        $owner = $this->user();
        $other = $this->user();
        $ware = $this->ware();
        app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($owner, $ware, 30, null, 'reward', 0);

        app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($other, $ware, 30, null, 'reward', 0);

        $this->assertSame(30, (int) $this->packs($owner, $ware)->first()->days);
        $this->assertSame(30, (int) $this->packs($other, $ware)->first()->days);
    }
}
