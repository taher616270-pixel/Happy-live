<?php

namespace Modules\Vip\Tests\Feature\Vip;

use Modules\Mall\Services\MallService;
use App\Helpers\UserCommon;
use Modules\Mall\Models\Pack;
use App\Models\User;
use Modules\Mall\Models\Ware;
use App\Services\UserService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\Vip\Entities\OVip;
use Modules\Vip\Entities\UserVip;
use Modules\Vip\Helpers\VipCommon;
use Modules\Vip\Services\Api\VipService;
use Tests\TestCase;

/**
 * #700 review (Youssef): the items staged for a VIP (packs.vip_user_id) belong to that subscription. They are not loose stock:
 *  1. send_pack cannot hand one to someone else (the subscription and its items would be split);
 *  2. a grant or a purchase of the SAME ware is a separate row - it never merges into the VIP's pack (the VIP's paid days would be lost);
 *  3. sendVip decides on the row under lock, inside the transaction (a switch-on in between is not overrun).
 */
class VipStagedItemsAreNotLooseStockTest extends TestCase
{
    use \Modules\Vip\Tests\Support\RegistersLegacyKinds;

    use \Modules\Vip\Tests\Support\RequiresTheStore;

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

    private function user(int $coinBalance = 0): User
    {
        $id = DB::table('users')->insertGetId(['name' => 'VSI', 'uid' => random_int(10000000, 99999999), 'coin_balance' => $coinBalance, 'created_at' => now(), 'updated_at' => now()]);

        return User::findOrFail($id);
    }

    /** a VIP level with one frame ware (type 4, a store ware: get_type 4, so it can also be bought) */
    private function level(): array
    {
        $level = random_int(100, 250);
        $ovip = OVip::create(['name' => 'QA-VSI-' . uniqid(), 'level' => $level, 'price' => 1000, 'expire' => 30, 'img' => 'qa/vip.png']);
        $priv = DB::table('vip_privileges')->insertGetId(['name' => 'qa-vsi-' . uniqid(), 'type' => 4, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('vip_prev')->insert(['o_vip_id' => $ovip->id, 'o_vip_privilege_id' => $priv]);
        $ware = Ware::query()->findOrFail(DB::table('wares')->insertGetId([
            'name' => 'QAVSI-' . uniqid(), 'enable' => 1, 'get_type' => 4, 'type' => 4, 'level' => $level, 'price' => 100, 'expire' => 7, 'num' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]));

        return [$ovip, $ware];
    }

    private function buyVip(User $u, OVip $ovip): UserVip
    {
        $this->assertTrue(VipCommon::createUserVip($ovip, $u, 30, null, '', 1, 0, 1000, 'buy-vip', null, 0));

        return UserVip::query()->where('user_id', $u->id)->where('vip_id', $ovip->id)->orderByDesc('id')->firstOrFail();
    }

    private function stagedPack(UserVip $uv): Pack
    {
        return Pack::query()->where('vip_user_id', $uv->id)->firstOrFail();
    }

    /** the user's rows of this ware that are NOT the VIP's */
    private function ownRows(User $u, Ware $ware)
    {
        return Pack::query()->where('user_id', $u->id)->where('target_id', $ware->id)->whereNull('vip_user_id')->get();
    }

    // ---- 1. send_pack

    public function test_send_pack_refuses_a_vips_staged_item_and_it_stays_with_the_sender(): void
    {
        $from = $this->user();
        $to = $this->user();
        [$ovip] = $this->level();
        $uv = $this->buyVip($from, $ovip);
        $pack = $this->stagedPack($uv);
        // exactly the shape the old lookup matched: unopened, not on, no end
        $this->assertNull($pack->expire);
        $this->assertSame(0, (int) $pack->is_used);

        $res = app(\Modules\Mall\Services\PackSender::class)->send($from, Request::create('/x', 'POST', ['pack_id' => $pack->id, 'to_user_id' => $to->id]));

        $this->assertSame(404, $res->getStatusCode());
        $this->assertSame($from->id, (int) $pack->fresh()->user_id, 'the item stays where its subscription is');
        $this->assertSame($uv->id, (int) $pack->fresh()->vip_user_id);
    }

    public function test_send_pack_still_sends_an_ordinary_unopened_pack(): void
    {
        $from = $this->user();
        $to = $this->user();
        [, $ware] = $this->level();
        // an ordinary item: the store asks the receiver for the VIP level of a ware that has one, and this is not that case
        DB::table('wares')->where('id', $ware->id)->update(['level' => 0]);
        $id = DB::table('packs')->insertGetId(['user_id' => $from->id, 'type' => 4, 'target_id' => $ware->id, 'get_type' => 4, 'num' => 1, 'days' => 7, 'expire' => null, 'is_used' => 0, 'using' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $res = app(\Modules\Mall\Services\PackSender::class)->send($from, Request::create('/x', 'POST', ['pack_id' => $id, 'to_user_id' => $to->id]));

        $this->assertSame(200, $res->getStatusCode());
        $this->assertSame($to->id, (int) DB::table('packs')->where('id', $id)->value('user_id'));
    }

    // ---- 2. a grant / a purchase of the same ware

    public function test_a_grant_of_the_same_ware_is_a_separate_row_and_the_vips_days_are_whole_after_use(): void
    {
        $u = $this->user();
        [$ovip, $ware] = $this->level();
        $uv = $this->buyVip($u, $ovip);
        $staged = $this->stagedPack($uv);
        $this->assertSame($ware->id, (int) $staged->target_id);

        $this->assertTrue((bool) app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($u, $ware, 7, null, 'gift', 0));

        $staged = $staged->fresh();
        $this->assertSame(30, (int) $staged->days, 'the VIP item did not take the granted days');
        $this->assertSame(1, (int) $staged->num);
        $this->assertNull($staged->expire);
        $own = $this->ownRows($u, $ware);
        $this->assertCount(1, $own, 'the grant is its own pack');
        $this->assertSame(7, (int) $own[0]->days);

        VipCommon::handleVipActivation($uv->fresh());

        $this->assertEqualsWithDelta(time() + 30 * 86400, (int) $this->stagedPack($uv)->expire, 10, 'the paid 30 days, whole');
        $this->assertSame(1, $this->ownRows($u, $ware)->count(), 'and no second bag row appeared');
    }

    public function test_a_purchase_of_the_same_ware_is_a_separate_row_and_the_vips_days_are_whole_after_use(): void
    {
        $u = $this->user(1000);
        [$ovip, $ware] = $this->level();
        // the ware is level-locked: the buyer needs an ACTIVE VIP of that level (another one), as a real buyer would
        DB::table('users_vips')->insert(['user_id' => $u->id, 'vip_id' => $ovip->id, 'level' => $ovip->level, 'expire' => time() + 864000, 'is_used' => 1, 'using' => 1, 'num_used' => 1, 'days' => 10, 'qty' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $uv = $this->buyVip($u, $ovip);
        $staged = $this->stagedPack($uv);

        $res = app(MallService::class)->buyWares($u, $ware->id, 1);

        $this->assertSame(200, $res->getStatusCode(), (string) $res->getContent());
        $staged = $staged->fresh();
        $this->assertSame(30, (int) $staged->days, 'the VIP item did not take the bought days');
        $this->assertSame(1, (int) $staged->num);
        $this->assertNull($staged->expire);
        $this->assertSame(0, (int) $staged->price, 'no price was added to the VIP item');
        $this->assertCount(1, $this->ownRows($u, $ware), 'the purchase is its own pack');

        VipCommon::handleVipActivation($uv->fresh());

        $this->assertEqualsWithDelta(time() + 30 * 86400, (int) $this->stagedPack($uv)->expire, 10, 'the paid 30 days, whole');
    }

    public function test_a_second_purchase_still_extends_the_bag_pack_not_the_vips(): void
    {
        $u = $this->user(1000);
        [$ovip, $ware] = $this->level();
        DB::table('users_vips')->insert(['user_id' => $u->id, 'vip_id' => $ovip->id, 'level' => $ovip->level, 'expire' => time() + 864000, 'is_used' => 1, 'using' => 1, 'num_used' => 1, 'days' => 10, 'qty' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $uv = $this->buyVip($u, $ovip);

        $this->assertSame(200, app(MallService::class)->buyWares($u, $ware->id, 1)->getStatusCode());
        $this->assertSame(200, app(MallService::class)->buyWares($u, $ware->id, 1)->getStatusCode());

        $own = $this->ownRows($u, $ware);
        $this->assertCount(1, $own);
        $this->assertSame(14, (int) $own[0]->days, 'two purchases of 7 days on the one bag pack');
        $this->assertSame(30, (int) $this->stagedPack($uv)->days);
    }

    // ---- 3. sendVip: the check is made again under lock

    public function test_send_vip_rechecks_inside_the_transaction_when_the_vip_was_switched_on_after_the_first_look(): void
    {
        $from = $this->user();
        $to = $this->user();
        [$ovip] = $this->level();
        $uv = $this->buyVip($from, $ovip);

        // the moment the receiver is looked up (right after the unlocked check) the owner's other device switches the VIP on
        $flipped = false;
        DB::listen(function ($q) use (&$flipped, $uv, $to) {
            if (! $flipped && str_contains($q->sql, 'from `users`') && (str_contains($q->sql, 'uid') || in_array($to->id, array_map('intval', $q->bindings), true))) {
                $flipped = true;
                DB::table('users_vips')->where('id', $uv->id)->update(['is_used' => 1, 'using' => 1, 'expire' => time() + 30 * 86400]);
            }
        });

        $request = Request::create('/x', 'POST', ['vip_id' => $uv->id, 'to_user_id' => $to->id]);
        $request->setUserResolver(fn () => $from);

        try {
            app(VipService::class)->sendVip($request);
            $this->fail('a VIP that is already on was handed over');
        } catch (\Exception $e) {
            $this->assertStringNotContainsString('Failed asserting', $e->getMessage());
        }

        $this->assertTrue($flipped, 'the probe never fired: the test does not prove anything');
        $this->assertSame($from->id, (int) $uv->fresh()->user_id);
        $this->assertSame($from->id, (int) $this->stagedPack($uv)->user_id);
    }

    public function test_send_vip_still_hands_over_an_unstarted_vip_with_its_items(): void
    {
        $from = $this->user();
        $to = $this->user();
        [$ovip] = $this->level();
        $uv = $this->buyVip($from, $ovip);
        $request = Request::create('/x', 'POST', ['vip_id' => $uv->id, 'to_user_id' => $to->id]);
        $request->setUserResolver(fn () => $from);

        $sent = app(VipService::class)->sendVip($request);

        $this->assertSame($to->id, (int) $sent->user_id);
        $this->assertSame($to->id, (int) $uv->fresh()->user_id);
        $this->assertSame($to->id, (int) $this->stagedPack($uv)->user_id);
        $this->assertSame('send-vip', $uv->fresh()->receive_type);
    }
}
