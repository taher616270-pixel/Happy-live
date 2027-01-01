<?php

namespace Modules\Vip\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;
use Modules\Mall\Services\PackService;
use App\Exceptions\InvalidDurationException;
use App\Facades\CustomNotification;
use App\Helpers\UserCommon;
use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\Admin;
use Modules\Mall\Models\Pack;
use Modules\Mall\Models\Ware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Modules\HostLevel\Http\Services\HostLevelService;
use Modules\Vip\Entities\OVip;
use Modules\Vip\Entities\UserVip;
use Modules\Vip\Helpers\VipCommon;

/**
 * voice-room/meow-live-backend#420, third round (adversarial review).
 *
 * - The ceiling must never turn a legitimate activation into an exception: a
 *   legacy pack with an absurd day count (the demo holds one with 900030) and a
 *   VIP bought for days x qty past the ceiling are CLAMPED when they start.
 *   Refusing there came after the same-type packs were switched off, so a
 *   failed activation also took off what the user was wearing.
 * - A prize that was skipped is not announced.
 * - The two-step flip store product -> type 100 -> expire 0 is closed.
 */
class StoreItemsDurationActivationAndAnnouncementsTest extends RegressionTestCase
{
    use \Modules\Vip\Tests\Support\RegistersLegacyKinds;

    use \Modules\Vip\Tests\Support\RequiresTheStore;

    /** the store's tests: skipped by name where the store is not installed; the rest run on the VIP alone */
    protected array $storeTests = [
        'test_a_vip_bought_for_more_than_the_ceiling_activates_and_its_items_end_at_the_ceiling',
        'test_host_level_does_not_tell_the_host_a_skipped_ware_arrived',
        'test_repeated_mall_purchases_cannot_walk_an_unstarted_pack_past_the_ceiling',
        'test_the_helpers_say_whether_they_wrote_a_pack',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Http::fake(['*' => Http::response([], 200)]);
        CustomNotification::spy();

        \App\Facades\RedisService::swap(new class {
            public function __call($method, $arguments)
            {
                return null;
            }
        });

        DB::table('app_features')->updateOrInsert(['slug' => 'mall'], ['status' => 1]);
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
    }

    private function rawWare(?int $expire, array $extra = []): Ware
    {
        $id = (int) DB::table('wares')->insertGetId(array_merge([
            'name' => 'QA-420C-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 4, 'get_type' => 4,
            'price' => 100, 'expire' => $expire, 'num' => 1, 'created_at' => now(), 'updated_at' => now(),
        ], $extra));

        return Ware::findOrFail($id);
    }

    private function rawPack(int $userId, int $wareId, array $x): int
    {
        return (int) DB::table('packs')->insertGetId(array_merge([
            'user_id' => $userId, 'type' => 4, 'get_type' => 4, 'target_id' => $wareId, 'num' => 1,
            'is_used' => 0, 'using' => 0, 'use_num' => 0, 'created_at' => now(), 'updated_at' => now(),
        ], $x));
    }

    private function msgs(int $userId): int
    {
        return (int) DB::table('official_messages')->where('user_id', $userId)->count();
    }

    /** #1274: the limit on typed days is fixed, the clock is not - what a grant made TODAY can reach is also bounded by the days left until the column's last second */
    private function daysToHorizon(): int
    {
        return intdiv(\App\Support\DayCount::horizon() - time(), 86400);
    }

    private function days(int $packId): float
    {
        return ((int) DB::table('packs')->where('id', $packId)->value('expire') - time()) / 86400;
    }

    // -------------------------------------------- 1. activation clamps, never throws

    public function test_a_legacy_pack_with_an_absurd_day_count_activates_and_ends_at_the_ceiling(): void
    {
        $user = $this->makeUser();
        $ware = $this->rawWare(7);

        foreach ([900030, 36500, 3700, 3650] as $days) {
            $id = $this->rawPack($user->id, $ware->id, ['days' => $days, 'expire' => null]);

            app(PackService::class)->usedPack($user, $id);

            $this->assertSame(1, (int) DB::table('packs')->where('id', $id)->value('is_used'), "days={$days} must activate");
            $left = $this->days($id);
            $expected = min($days, \App\Support\DayCount::maxDays(), $this->daysToHorizon());
            $this->assertGreaterThan($expected - 2, $left, "days={$days} is clamped to the ceiling, not shortened to nothing");
            $this->assertLessThanOrEqual($expected + 2, $left, "days={$days} must never become more than the ceiling (and never 0 = permanent)");
        }
    }

    /** #732 (owner: no item is for ever): a never-opened pack with no days is no longer opened into a permanent one. */
    public function test_a_normal_pack_activates_and_a_legacy_no_days_pack_is_refused_not_made_permanent(): void
    {
        $user = $this->makeUser();
        $ware = $this->rawWare(7);

        $seven = $this->rawPack($user->id, $ware->id, ['days' => 7, 'expire' => null]);
        app(PackService::class)->usedPack($user, $seven);
        $this->assertEqualsWithDelta(7, $this->days($seven), 0.01);

        $legacy = $this->rawPack($user->id, $ware->id, ['days' => 0, 'expire' => null]);
        try {
            app(PackService::class)->usedPack($user, $legacy);
            $this->fail('a pack with no days was activated');
        } catch (\Exception $e) {
            $this->assertSame('Item not found', $e->getMessage());
        }
        $this->assertNull(DB::table('packs')->where('id', $legacy)->value('expire'), 'not opened, not permanent');
    }

    public function test_activating_a_clamped_pack_does_not_leave_the_user_wearing_nothing(): void
    {
        $user = $this->makeUser();
        $ware = $this->rawWare(7);
        $this->rawPack($user->id, $ware->id, ['days' => 7, 'expire' => time() + 5 * 86400, 'is_used' => 1, 'using' => 1, 'use_num' => 1]);
        $other = $this->rawPack($user->id, $ware->id, ['days' => 3700, 'expire' => null]);

        app(PackService::class)->usedPack($user, $other);

        $this->assertSame(1, (int) DB::table('packs')->where('id', $other)->value('is_used'), 'the activation went through');
        $this->assertSame(1, DB::table('packs')->where('user_id', $user->id)->where('type', 4)->where('is_used', 1)->count(), 'exactly one frame is on');
    }

    private function vipFixture(int $days, int $qty): array
    {
        $ware = Ware::create(['get_type' => 4, 'type' => 4, 'name' => 'QA-420C-VIPW-' . uniqid(), 'price' => 500, 'enable' => 1, 'expire' => 30, 'show_img' => '1.png', 'level' => null]);
        $vip = OVip::create(['name' => 'QA-VIP-' . uniqid(), 'level' => random_int(100, 250), 'price' => 1000, 'expire' => 30, 'img' => 'qa/vip.png']);
        $ware->update(['level' => $vip->level, 'is_active_for_vip' => 1]);
        $priv = DB::table('vip_privileges')->insertGetId(['name' => 'QA-PRIV-' . uniqid(), 'type' => 4, 'created_at' => now(), 'updated_at' => now()]);
        $vip->privilegs()->attach($priv);
        $user = $this->makeUser();
        $userVip = UserVip::create([
            'type' => 0, 'sender_id' => 0, 'user_id' => $user->id, 'vip_id' => $vip->id, 'expire' => null, 'days' => $days, 'qty' => $qty,
            'price' => $vip->price, 'total' => $vip->price, 'is_used' => 0, 'using' => 0, 'num_used' => 0,
        ]);

        return [$user, $ware, $userVip];
    }

    public function test_a_vip_bought_for_more_than_the_ceiling_activates_and_its_items_end_at_the_ceiling(): void
    {
        foreach ([[4000, 1], [365, 12], [3650, 12]] as [$days, $qty]) {
            [$user, $ware, $userVip] = $this->vipFixture($days, $qty);

            VipCommon::handleVipActivation($userVip->fresh());

            $pack = DB::table('packs')->where('user_id', $user->id)->where('target_id', $ware->id)->first();
            $this->assertNotNull($pack, "days={$days} qty={$qty}: the VIP's item must be granted, not thrown away");
            $left = ((int) $pack->expire - time()) / 86400;
            $expected = min($days * $qty, \App\Support\DayCount::maxDays(), $this->daysToHorizon());
            $this->assertGreaterThan($expected - 2, $left);
            $this->assertLessThanOrEqual($expected + 2, $left);
        }
    }

    // -------------------------------------------- 2. every way a pack reached 900030

    public function test_the_panel_cannot_stretch_an_unstarted_pack_past_the_ceiling_by_typing_a_huge_number(): void
    {
        $user = $this->makeUser();
        $ware = $this->rawWare(30);
        $id = $this->rawPack($user->id, $ware->id, ['days' => 30, 'expire' => null]);

        // admin/pack/free used to do `$pack->days += $request->days` with no ceiling at all;
        // 30 + 900000 is exactly the demo's 900030.
        $adminId = DB::table('admin_users')->insertGetId(['email' => 'qa_420c_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator', 'type' => 'admin']), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $this->app['auth']->forgetGuards();
        $this->actingAs(Admin::find($adminId), 'admin')->post('/admin/pack/free', ['id' => $id, 'type' => 0, 'days' => 900000]);

        $this->assertSame(30, (int) DB::table('packs')->where('id', $id)->value('days'));
    }

    public function test_adjust_stops_exactly_at_the_ceiling_on_both_kinds_of_pack(): void
    {
        $user = $this->makeUser();
        $ware = $this->rawWare(7);

        $max = \App\Support\DayCount::maxDays();
        $unstarted = Pack::findOrFail($this->rawPack($user->id, $ware->id, ['days' => $max - 10, 'expire' => null]));
        \Modules\Mall\Support\PackDuration::adjust($unstarted, 10, true);
        $this->assertSame($max, (int) DB::table('packs')->where('id', $unstarted->id)->value('days'), 'exactly the ceiling is allowed');

        try {
            \Modules\Mall\Support\PackDuration::adjust(Pack::findOrFail($unstarted->id), 1, true);
            $this->fail('one day past the ceiling on an unstarted pack was allowed');
        } catch (InvalidDurationException $e) {
            $this->assertSame($max, (int) DB::table('packs')->where('id', $unstarted->id)->value('days'));
        }

        // Anchored to the horizon, not to time(): the horizon is fixed (2106) while "now" moves, so "max days from now" stops fitting under it as the days pass.
        $running = Pack::findOrFail($this->rawPack($user->id, $ware->id, ['days' => 7, 'expire' => \App\Support\DayCount::horizon() - 10 * 86400]));
        \Modules\Mall\Support\PackDuration::adjust($running, 10, true);
        $this->assertSame(\App\Support\DayCount::horizon(), (int) DB::table('packs')->where('id', $running->id)->value('expire'), 'a running pack may end exactly at the horizon');

        try {
            \Modules\Mall\Support\PackDuration::adjust(Pack::findOrFail($running->id), 1, true);
            $this->fail('a day past the horizon on a running pack was allowed');
        } catch (InvalidDurationException $e) {
            $this->assertSame(\App\Support\DayCount::horizon(), (int) DB::table('packs')->where('id', $running->id)->value('expire'));
        }
    }

    public function test_repeated_mall_purchases_cannot_walk_an_unstarted_pack_past_the_ceiling(): void
    {
        $buyer = $this->makeUser(['coin_balance' => 0]);
        Sanctum::actingAs($buyer);
        $ware = $this->rawWare(30, ['price' => 0]);
        $id = $this->rawPack($buyer->id, $ware->id, ['days' => \App\Support\DayCount::maxDays() - 10, 'expire' => null]);

        $this->postJson('/api/mall/buy', ['ware_id' => $ware->id, 'qty' => 1])->assertStatus(405);

        $this->assertSame(\App\Support\DayCount::maxDays() - 10, (int) DB::table('packs')->where('id', $id)->value('days'));
    }

    public function test_a_day_count_given_as_a_string_is_judged_by_its_value(): void
    {
        $this->assertFalse(\App\Support\DayCount::isValidDays((string) (\App\Support\DayCount::maxDays() + 1)));
        $this->assertTrue(\App\Support\DayCount::isValidDays((string) \App\Support\DayCount::maxDays()));
    }

    // -------------------------------------------- 3. a skipped prize is not announced

    public function test_host_level_does_not_tell_the_host_a_skipped_ware_arrived(): void
    {
        $this->requireFeatures('HostLevel');   // the host level's reward screen is its own feature's
        $user = $this->makeUser(['coin_balance' => 0]);
        $good = $this->rawWare(5);
        $bad = $this->rawWare(0);

        (new HostLevelService)->assignReward($user->fresh(), collect([(object) ['type' => 'ware', 'target' => $good->id, 'expire' => 0]]));
        $withGood = $this->msgs($user->id);
        $this->assertGreaterThan(0, $withGood, 'control: a real prize is announced');

        (new HostLevelService)->assignReward($user->fresh(), collect([(object) ['type' => 'ware', 'target' => $bad->id, 'expire' => 0]]));
        $this->assertSame($withGood, $this->msgs($user->id), 'a skipped prize adds no "you received" message');
    }

    public function test_the_helpers_say_whether_they_wrote_a_pack(): void
    {
        $user = $this->makeUser();
        $good = $this->rawWare(5);
        $bad = $this->rawWare(0);

        $this->assertTrue(app(\Modules\Mall\Support\Packs\PackGrant::class)->addEvintsWareToUser($user, $good, 0, null, 'qa'));
        $this->assertFalse(app(\Modules\Mall\Support\Packs\PackGrant::class)->addEvintsWareToUser($user, $bad, 0, null, 'qa'));
        $this->assertTrue(app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $good, 0, null, 'qa', 0));
        $this->assertFalse(app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $bad, 0, null, 'qa', 0));
    }

    // -------------------------------------------- 4. type flip, in either number of steps

    public function test_turning_a_product_into_another_type_never_drops_its_duration(): void
    {
        // #425: nothing is exempt any more, so the flip is only ever as good as the days the row keeps.
        foreach ([[25, 0], [100, 0]] as [$type, $expire]) {
            $ware = Ware::create(['get_type' => 4, 'type' => 4, 'name' => 'QA-420C-FLIP', 'price' => 10, 'enable' => 1, 'expire' => 7]);

            try {
                $ware->update(['type' => $type, 'expire' => $expire]);
                $this->fail("type 4 -> {$type} with expire {$expire} was allowed");
            } catch (InvalidDurationException $e) {
                $this->assertSame(4, (int) DB::table('wares')->where('id', $ware->id)->value('type'));
            }
        }

        $kept = Ware::create(['get_type' => 4, 'type' => 4, 'name' => 'QA-420C-FLIPOK', 'price' => 10, 'enable' => 1, 'expire' => 7, 'value' => 'qa420c' . uniqid()]);
        $kept->update(['type' => 25]);
        $this->assertSame(25, (int) DB::table('wares')->where('id', $kept->id)->value('type'));
        $this->assertSame(7, (int) DB::table('wares')->where('id', $kept->id)->value('expire'));
    }
}
