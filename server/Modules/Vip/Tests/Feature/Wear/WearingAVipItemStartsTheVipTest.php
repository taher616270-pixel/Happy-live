<?php

namespace Modules\Vip\Tests\Feature\Wear;

use Modules\Mall\Models\Pack;
use App\Models\User;
use Modules\Mall\Services\Wear\WearException;
use Modules\Mall\Services\Wear\WearService;
use Modules\Mall\Services\Wear\WearSource;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\Vip\Entities\OVip;
use Modules\Vip\Entities\UserVip;
use Modules\Vip\Helpers\VipCommon;
use Modules\Vip\Repositories\UserVipRepository;
use Tests\TestCase;

/**
 * #700 (owner 10-08): the items of a VIP's level are in the bag from the purchase, unopened. Putting on ANY of them while the VIP was never
 * switched on switches the WHOLE VIP on - the VIP's "use" path: one end for the subscription and all its items, from that moment; any
 * other VIP off. The VIP's "use" button afterwards does not restart the clock.
 */
class WearingAVipItemStartsTheVipTest extends TestCase
{
    use \Modules\Vip\Tests\Support\RegistersLegacyKinds;

    use \Modules\Vip\Tests\Support\RequiresTheStore;

    /** the store's tests: skipped by name where the store is not installed; the rest run on the VIP alone */
    protected array $storeTests = [
        'test_a_purchased_vip_has_its_worn_items_in_the_bag_unopened_and_is_itself_not_started',
        'test_a_vip_given_already_on_gets_its_items_from_the_activation',
        'test_a_vip_item_that_is_not_the_users_own_cannot_start_someone_elses_vip',
        'test_an_item_of_a_vip_that_ended_after_it_was_switched_on_throws_and_does_not_reopen_it',
        'test_an_item_of_a_vip_that_was_closed_after_it_was_switched_on_throws_and_does_not_reopen_it',
        'test_an_item_of_a_vip_that_was_switched_on_and_off_does_not_reopen_it',
        'test_another_vip_that_was_on_is_switched_off',
        'test_every_item_gets_the_subscriptions_end_not_a_clock_of_its_own',
        'test_sending_an_unstarted_vip_takes_its_staged_items_to_the_receiver',
        'test_the_bag_says_which_items_start_a_vip_and_sends_days_and_end',
        'test_the_use_button_afterwards_does_not_restart_the_clock',
        'test_the_use_button_on_a_staged_vip_opens_the_staged_items_without_copies',
        'test_wearing_one_item_after_ten_days_in_the_bag_starts_the_whole_vip_from_now_with_one_end',
        'test_wearing_the_wabble_of_the_vip_starts_it_too',
    ];

    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('needs the MySQL schema');
        }
        Queue::fake();
        Http::fake();
    }

    private function user(): User
    {
        $id = DB::table('users')->insertGetId(['name' => 'VIPQA', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return User::findOrFail($id);
    }

    /** @return array{0:OVip,1:array<int,int>} a VIP level with a frame (4), an entrance (6) and a wabble (12), type => ware id */
    private function level(): array
    {
        $level = random_int(100, 250);
        $ovip = OVip::create(['name' => 'QA-V700-' . uniqid(), 'level' => $level, 'price' => 1000, 'expire' => 30, 'img' => 'qa/vip.png']);
        $wares = [];
        foreach ([4, 6, 12] as $type) {
            $priv = DB::table('vip_privileges')->insertGetId(['name' => 'qa-700-' . $type . '-' . uniqid(), 'type' => $type, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('vip_prev')->insert(['o_vip_id' => $ovip->id, 'o_vip_privilege_id' => $priv]);
            $wares[$type] = (int) DB::table('wares')->insertGetId(['name' => 'QA700-' . $type . uniqid(), 'enable' => 1, 'get_type' => 1, 'type' => $type, 'level' => $level, 'price' => 1, 'expire' => 30, 'num' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }

        return [$ovip, $wares];
    }

    private function buyVip(User $u, OVip $ovip, int $days = 30): UserVip
    {
        $this->assertTrue(VipCommon::createUserVip($ovip, $u, $days, null, '', 1, 0, 1000, 'buy-vip', null, 0));

        return UserVip::query()->where('user_id', $u->id)->where('vip_id', $ovip->id)->firstOrFail();
    }

    /** @return \Illuminate\Support\Collection<int, Pack> type => pack */
    private function packsOf(UserVip $uv)
    {
        return Pack::query()->where('vip_user_id', $uv->id)->get()->keyBy('type');
    }

    public function test_a_purchased_vip_has_its_worn_items_in_the_bag_unopened_and_is_itself_not_started(): void
    {
        $u = $this->user();
        [$ovip, $wares] = $this->level();

        $uv = $this->buyVip($u, $ovip);

        $this->assertNull($uv->expire);
        $this->assertSame(0, (int) $uv->is_used);
        $packs = $this->packsOf($uv);
        $this->assertSame([4, 6, 12], $packs->keys()->sort()->values()->all());
        foreach ($packs as $type => $p) {
            $this->assertNull($p->expire, "type {$type}: no end before the VIP starts");
            $this->assertSame(30, (int) $p->days);
            $this->assertSame(0, (int) $p->is_used);
            $this->assertSame($wares[$type], (int) $p->target_id);
            $this->assertSame(1, (int) $p->get_type);
        }
        $this->assertSame(0, (int) $packs[12]->use_num);
    }

    public function test_wearing_one_item_after_ten_days_in_the_bag_starts_the_whole_vip_from_now_with_one_end(): void
    {
        $u = $this->user();
        [$ovip] = $this->level();
        $uv = $this->buyVip($u, $ovip);
        $past = now()->subDays(10);
        DB::table('users_vips')->where('id', $uv->id)->update(['created_at' => $past, 'updated_at' => $past]);
        DB::table('packs')->where('vip_user_id', $uv->id)->update(['created_at' => $past, 'updated_at' => $past]);
        $frame = $this->packsOf($uv)[4];

        app(WearService::class)->wear($u, $frame, WearSource::Bag);

        $uv = $uv->fresh();
        $this->assertSame(1, (int) $uv->is_used);
        $this->assertSame(1, (int) $uv->using);
        $this->assertEqualsWithDelta(time() + 30 * 86400, (int) $uv->expire, 10, 'from the wear, not from the purchase');
        $packs = $this->packsOf($uv);
        $this->assertCount(3, $packs, 'no second copy of an item');
        foreach ($packs as $type => $p) {
            $this->assertSame((int) $uv->expire, (int) $p->expire, "type {$type}: one end for the subscription and every item");
            $this->assertSame(1, (int) $p->is_used, "type {$type}: all of the VIP is on");
        }
        $this->assertSame($packs[4]->id, app(WearService::class)->worn($u, 4)?->id);
        $this->assertSame($packs[12]->id, app(WearService::class)->worn($u, 12)?->id);
        $this->assertSame((int) $packs[4]->target_id, (int) DB::table('users')->where('id', $u->id)->value('dress_1'));
    }

    public function test_wearing_the_wabble_of_the_vip_starts_it_too(): void
    {
        $u = $this->user();
        [$ovip] = $this->level();
        $uv = $this->buyVip($u, $ovip);

        app(WearService::class)->wear($u, $this->packsOf($uv)[12], WearSource::Bag);

        $this->assertSame(1, (int) $uv->fresh()->is_used);
        $this->assertSame(1, (int) $this->packsOf($uv)[4]->is_used, 'a frame of the same VIP came on with it');
    }

    public function test_another_vip_that_was_on_is_switched_off(): void
    {
        $u = $this->user();
        [$ovipA] = $this->level();
        [$ovipB] = $this->level();
        $a = $this->buyVip($u, $ovipA);
        VipCommon::handleVipActivation($a->fresh());
        $this->assertSame(1, (int) $a->fresh()->is_used);
        $b = $this->buyVip($u, $ovipB);

        app(WearService::class)->wear($u, $this->packsOf($b)[4], WearSource::Bag);

        $this->assertSame(1, (int) $b->fresh()->is_used);
        $this->assertSame(0, (int) $a->fresh()->is_used, 'only one VIP is on');
        $this->assertSame(0, (int) $this->packsOf($a)[4]->is_used);
    }

    public function test_the_use_button_afterwards_does_not_restart_the_clock(): void
    {
        $u = $this->user();
        [$ovip] = $this->level();
        $uv = $this->buyVip($u, $ovip);
        app(WearService::class)->wear($u, $this->packsOf($uv)[4], WearSource::Bag);
        $end = (int) $uv->fresh()->expire;
        // the subscription started 5 days ago, as far as the end is concerned
        DB::table('users_vips')->where('id', $uv->id)->update(['expire' => $end - 5 * 86400]);
        DB::table('packs')->where('vip_user_id', $uv->id)->update(['expire' => $end - 5 * 86400]);

        VipCommon::handleVipActivation($uv->fresh());

        $this->assertSame($end - 5 * 86400, (int) $uv->fresh()->expire, 'the counter is not reset');
        $this->assertCount(3, $this->packsOf($uv));
        $this->assertSame([$end - 5 * 86400], $this->packsOf($uv)->pluck('expire')->map(fn ($e) => (int) $e)->unique()->values()->all());
    }

    public function test_the_use_button_on_a_staged_vip_opens_the_staged_items_without_copies(): void
    {
        $u = $this->user();
        [$ovip] = $this->level();
        $uv = $this->buyVip($u, $ovip);
        $ids = $this->packsOf($uv)->pluck('id')->sort()->values()->all();

        VipCommon::handleVipActivation($uv->fresh());

        $packs = $this->packsOf($uv);
        $this->assertSame($ids, $packs->pluck('id')->sort()->values()->all(), 'the staged packs are the ones opened');
        $this->assertSame((int) $uv->fresh()->expire, (int) $packs[4]->expire);
        $this->assertSame(1, (int) $packs[4]->is_used);
    }

    public function test_an_item_of_a_vip_that_was_switched_on_and_off_does_not_reopen_it(): void
    {
        $u = $this->user();
        [$ovip] = $this->level();
        $uv = $this->buyVip($u, $ovip);
        VipCommon::handleVipActivation($uv->fresh());
        VipCommon::deactivateVip($uv->fresh());
        $this->assertSame(0, (int) $uv->fresh()->is_used);

        $this->expectException(WearException::class);
        app(WearService::class)->wear($u, $this->packsOf($uv)[4]->fresh(), WearSource::Bag);
    }

    public function test_a_vip_given_already_on_gets_its_items_from_the_activation(): void
    {
        $u = $this->user();
        [$ovip] = $this->level();

        $this->assertTrue(VipCommon::createUserVip($ovip, $u, 30, null, '', 1, 0, 0, 'dash', true, 0));

        $this->assertGreaterThan(0, Pack::query()->where('user_id', $u->id)->count(), 'the activation of an on VIP writes its items (#1301: it used to write none)');
    }

    public function test_sending_an_unstarted_vip_takes_its_staged_items_to_the_receiver(): void
    {
        $from = $this->user();
        $to = $this->user();
        DB::table('users')->where('id', $to->id)->update(['uid' => 71234567]);
        [$ovip] = $this->level();
        $uv = $this->buyVip($from, $ovip);
        $request = \Illuminate\Http\Request::create('/x', 'POST', ['vip_id' => $uv->id, 'to_user_id' => $to->id]);
        $request->setUserResolver(fn () => $from);

        app(\Modules\Vip\Services\Api\VipService::class)->sendVip($request);

        $this->assertSame($to->id, (int) $uv->fresh()->user_id);
        $this->assertSame([$to->id], $this->packsOf($uv)->pluck('user_id')->map(fn ($i) => (int) $i)->unique()->values()->all());
        app(WearService::class)->wear($to, $this->packsOf($uv)[4]->fresh(), WearSource::Bag);
        $this->assertSame(1, (int) $uv->fresh()->is_used, 'and the receiver starts it by wearing');
    }

    public function test_the_bag_says_which_items_start_a_vip_and_sends_days_and_end(): void
    {
        $u = $this->user();
        [$ovip] = $this->level();
        $uv = $this->buyVip($u, $ovip);
        \Laravel\Sanctum\Sanctum::actingAs($u);
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class]);
        $frame = $this->packsOf($uv)[4];

        $row = collect($this->getJson('/api/user_info/my_pack?type=4')->assertStatus(200)->json('data'))->firstWhere('id', $frame->id);
        $this->assertNotNull($row, 'the item is in the bag before the VIP starts');
        $this->assertTrue($row['starts_vip']);
        $this->assertSame(30, $row['days']);
        $this->assertSame('30', (string) $row['expire']);

        app(WearService::class)->wear($u, $frame, WearSource::Bag);
        $row = collect($this->getJson('/api/user_info/my_pack?type=4')->assertStatus(200)->json('data'))->firstWhere('id', $frame->id);
        $this->assertFalse($row['starts_vip']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} /', (string) $row['expire']);
    }

    public function test_every_item_gets_the_subscriptions_end_not_a_clock_of_its_own(): void
    {
        $u = $this->user();
        [$ovip] = $this->level();
        $uv = $this->buyVip($u, $ovip);
        DB::table('packs')->where('vip_user_id', $uv->id)->update(['days' => 7]);   // whatever the item's own days say

        app(WearService::class)->wear($u, $this->packsOf($uv)[4]->fresh(), WearSource::Bag);

        $end = (int) $uv->fresh()->expire;
        $this->assertEqualsWithDelta(time() + 30 * 86400, $end, 10);
        $this->assertSame([$end], $this->packsOf($uv)->pluck('expire')->map(fn ($e) => (int) $e)->unique()->values()->all());
    }

    public function test_a_vip_given_already_on_is_not_a_never_switched_on_one(): void
    {
        $u = $this->user();
        [$ovip] = $this->level();
        $this->assertTrue(VipCommon::createUserVip($ovip, $u, 30, null, '', 1, 0, 0, 'dash', true, 0));
        $uv = UserVip::query()->where('user_id', $u->id)->firstOrFail();

        $this->assertNotNull($uv->expire, 'on, and its end is set (#1301: it used to stay NULL)');
        $this->assertFalse(VipCommon::isNeverActivated($uv), 'an item cannot start what is already on');
    }

    public function test_the_hook_never_starts_another_users_vip(): void
    {
        $owner = $this->user();
        $other = $this->user();
        [$ovip] = $this->level();
        $uv = $this->buyVip($owner, $ovip);

        VipCommon::activateOnFirstWear($other, $uv->id);

        $this->assertSame(0, (int) $uv->fresh()->is_used);
        $this->assertNull($uv->fresh()->expire);
    }

    public function test_a_vip_item_that_is_not_the_users_own_cannot_start_someone_elses_vip(): void
    {
        $owner = $this->user();
        $other = $this->user();
        [$ovip] = $this->level();
        $uv = $this->buyVip($owner, $ovip);
        $pack = $this->packsOf($uv)[4];

        try {
            app(WearService::class)->wear($other, $pack, WearSource::Bag);
            $this->fail('another user wore a pack that is not theirs');
        } catch (WearException) {
            // expected
        }

        $this->assertSame(0, (int) $uv->fresh()->is_used);
        $this->assertNull($uv->fresh()->expire);
    }

    public function test_an_item_of_a_vip_that_ended_after_it_was_switched_on_throws_and_does_not_reopen_it(): void
    {
        $u = $this->user();
        [$ovip] = $this->level();
        $uv = $this->buyVip($u, $ovip);
        VipCommon::handleVipActivation($uv->fresh());
        $ended = time() - 100;
        DB::table('users_vips')->where('id', $uv->id)->update(['expire' => $ended, 'is_used' => 0, 'using' => 0]);
        DB::table('packs')->where('vip_user_id', $uv->id)->update(['expire' => $ended, 'is_used' => 0, 'using' => 0]);

        try {
            app(WearService::class)->wear($u, $this->packsOf($uv)[4]->fresh(), WearSource::Bag);
            $this->fail('the item of an ended VIP was put on');
        } catch (WearException) {
            // expected
        }

        $this->assertSame($ended, (int) $uv->fresh()->expire, 'the end is not moved');
        $this->assertSame(0, (int) $uv->fresh()->is_used);
        $this->assertSame(0, (int) $this->packsOf($uv)[4]->is_used);
    }

    public function test_an_item_of_a_vip_that_was_closed_after_it_was_switched_on_throws_and_does_not_reopen_it(): void
    {
        $u = $this->user();
        [$ovip] = $this->level();
        $uv = $this->buyVip($u, $ovip);
        VipCommon::handleVipActivation($uv->fresh());
        $end = (int) $uv->fresh()->expire;
        DB::table('users_vips')->where('id', $uv->id)->update(['deleted_at' => now(), 'is_used' => 0, 'using' => 0]);
        DB::table('packs')->where('vip_user_id', $uv->id)->update(['is_used' => 0, 'using' => 0]);

        try {
            app(WearService::class)->wear($u, $this->packsOf($uv)[4]->fresh(), WearSource::Bag);
            $this->fail('the item of a closed VIP was put on');
        } catch (WearException) {
            // expected
        }

        $row = DB::table('users_vips')->where('id', $uv->id)->first();
        $this->assertNotNull($row->deleted_at);
        $this->assertSame(0, (int) $row->is_used);
        $this->assertSame($end, (int) $row->expire);
    }

    public function test_a_vip_with_an_end_set_is_not_a_never_switched_on_one_even_when_it_is_off(): void
    {
        $u = $this->user();
        [$ovip] = $this->level();
        $uv = $this->buyVip($u, $ovip);
        $this->assertTrue(VipCommon::isNeverActivated($uv->fresh()));

        // off, never on, but with an end already written (an admin's edit, an old row): not "never activated" any more
        DB::table('users_vips')->where('id', $uv->id)->update(['expire' => time() + 5 * 86400]);
        $this->assertFalse(VipCommon::isNeverActivated($uv->fresh()), 'an end set means it already ran');

        VipCommon::activateOnFirstWear($u, $uv->id);
        $this->assertSame(0, (int) $uv->fresh()->is_used, 'the hook does not start it');
        DB::table('users_vips')->where('id', $uv->id)->update(['expire' => null, 'deleted_at' => now()]);
        $this->assertFalse(VipCommon::isNeverActivated(UserVip::withTrashed()->findOrFail($uv->id)), 'a closed VIP is never started by an item');
        VipCommon::activateOnFirstWear($u, $uv->id);
        $this->assertSame(0, (int) DB::table('users_vips')->where('id', $uv->id)->value('is_used'));
    }
}
