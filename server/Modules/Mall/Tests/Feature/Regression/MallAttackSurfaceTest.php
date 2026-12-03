<?php

namespace Modules\Mall\Tests\Feature\Regression;

use App\Facades\CustomNotification;
use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Support\UserPayload;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * Money and security attack surface of the store, from the 11-03 review (Mariam): the price comes from the server, a quantity is a whole number,
 * a level-locked or unknown-kind product is never delivered, a failing delivery gives the coins back, packs of other users cannot be touched.
 */
class MallAttackSurfaceTest extends RegressionTestCase
{
    use \Modules\Mall\Tests\Support\OpensTheWallet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWallet();
        Queue::fake();
        Http::fake();
        CustomNotification::spy();
        \App\Facades\RedisService::swap(new class { public function __call($m, $a) { return null; } });
        DB::table('app_features')->updateOrInsert(['slug' => 'mall'], ['status' => 1]);
        \App\Support\FeatureSwitch::flush();
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
    }

    private function ware(array $o = []): int
    {
        return (int) DB::table('wares')->insertGetId($o + [
            'name' => 'MQ-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 4, 'get_type' => 4,
            'price' => 100, 'expire' => 7, 'num' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }


    private function bal(int $id): int { return (int) DB::table('users')->where('id', $id)->value('coin_balance'); }

    public function test_A_price_in_the_body_is_ignored(): void
    {
        $u = $this->makeUser(['coin_balance' => 1000]); $w = $this->ware();
        Sanctum::actingAs($u);
        $this->postJson('/api/mall/buy', ['ware_id' => $w, 'qty' => 1, 'price' => 1, 'total' => 1, 'amount' => 1, 'total_price' => 1])->assertOk();
        $this->assertSame(900, $this->bal($u->id));
    }

    public function test_B_bad_quantities_move_nothing(): void
    {
        $u = $this->makeUser(['coin_balance' => 100000]); $w = $this->ware();
        Sanctum::actingAs($u);
        foreach ([-1, '-1', 1.5, '1.5', '1e1', [1], 'abc', true, '+2', '0x2', 2.0e30, '99999999999999999999'] as $q) {
            $r = $this->postJson('/api/mall/buy', ['ware_id' => $w, 'qty' => $q]);
            $this->assertNotSame(200, $r->getStatusCode(), 'qty ' . json_encode($q) . ' sold');
            $this->assertSame(100000, $this->bal($u->id), 'qty ' . json_encode($q) . ' charged');
            $this->assertSame(0, DB::table('packs')->where('user_id', $u->id)->count(), 'qty ' . json_encode($q) . ' delivered');
        }
    }

    public function test_B2_zero_like_quantity_is_one_unit_charged_one_unit(): void
    {
        foreach ([0, '0', null, [], ''] as $q) {
            $u = $this->makeUser(['coin_balance' => 1000]); $w = $this->ware();
            Sanctum::actingAs($u);
            $this->postJson('/api/mall/buy', ['ware_id' => $w, 'qty' => $q])->assertOk();
            $p = DB::table('packs')->where('user_id', $u->id)->first();
            $this->assertSame(900, $this->bal($u->id), json_encode($q));
            $this->assertSame(1, (int) $p->num); $this->assertSame(7, (int) $p->days);
        }
    }

    public function test_C_send_pack_does_not_hand_a_level_locked_item_to_a_user_without_the_level(): void
    {
        $a = $this->makeUser(['coin_balance' => 1000]); $b = $this->makeUser(['coin_balance' => 0]);
        UserPayload::register('membership_held', 'vip', fn ($uid, $r, $ctx) => (int) $uid === (int) $a->id);
        $w = $this->ware(['level' => 3]);
        Sanctum::actingAs($b);
        $this->postJson('/api/mall/buy', ['ware_id' => $w])->assertStatus(404);
        Sanctum::actingAs($a);
        $this->postJson('/api/mall/send', ['ware_id' => $w, 'to_id' => $b->id])->assertStatus(404);
        $this->postJson('/api/mall/buy', ['ware_id' => $w])->assertOk();
        $pid = (int) DB::table('packs')->where('user_id', $a->id)->value('id');
        $this->postJson('/api/send_pack', ['pack_id' => $pid, 'to_user_id' => $b->id])->assertStatus(404);
        $this->assertSame($a->id, (int) DB::table('packs')->where('id', $pid)->value('user_id'), 'the pack stayed with its holder');
        Sanctum::actingAs($b);
        $this->postJson('/api/user_info/use_pack_item', ['item_id' => $pid])->assertStatus(400);
        $this->assertNull(DB::table('users')->where('id', $b->id)->value('dress_1'));
    }

    public function test_C2_send_pack_to_a_user_who_has_the_level_still_works(): void
    {
        $a = $this->makeUser(['coin_balance' => 1000]); $b = $this->makeUser(['coin_balance' => 0]);
        UserPayload::register('membership_held', 'vip', fn ($uid, $r, $ctx) => true);
        $w = $this->ware(['level' => 3]);
        Sanctum::actingAs($a);
        $this->postJson('/api/mall/buy', ['ware_id' => $w])->assertOk();
        $pid = (int) DB::table('packs')->where('user_id', $a->id)->value('id');
        $this->postJson('/api/send_pack', ['pack_id' => $pid, 'to_user_id' => $b->id])->assertOk();
        $this->assertSame($b->id, (int) DB::table('packs')->where('id', $pid)->value('user_id'));
    }

public function test_D_send_pack_to_a_holder_is_refused_and_keeps_one_row(): void
    {
        $a = $this->makeUser(['coin_balance' => 1000]); $b = $this->makeUser(['coin_balance' => 1000]);
        $w = $this->ware();
        Sanctum::actingAs($b);
        $this->postJson('/api/mall/buy', ['ware_id' => $w])->assertOk();
        Sanctum::actingAs($a);
        $this->postJson('/api/mall/buy', ['ware_id' => $w])->assertOk();
        $pid = (int) DB::table('packs')->where('user_id', $a->id)->value('id');
        $this->postJson('/api/send_pack', ['pack_id' => $pid, 'to_user_id' => $b->id])->assertStatus(405);
        $this->assertSame(1, DB::table('packs')->where('user_id', $b->id)->where('target_id', $w)->count());
        $this->assertSame($a->id, (int) DB::table('packs')->where('id', $pid)->value('user_id'));
    }

    public function test_D2_send_pack_replaces_an_expired_row_of_the_receiver(): void
    {
        $a = $this->makeUser(['coin_balance' => 1000]); $b = $this->makeUser();
        $w = $this->ware();
        $stale = $this->packFor($b->id, $w, ['expire' => time() - 100, 'using' => 1]);
        Sanctum::actingAs($a);
        $this->postJson('/api/mall/buy', ['ware_id' => $w])->assertOk();
        $pid = (int) DB::table('packs')->where('user_id', $a->id)->value('id');
        $this->postJson('/api/send_pack', ['pack_id' => $pid, 'to_user_id' => $b->id])->assertOk();
        $this->assertSame(1, DB::table('packs')->where('user_id', $b->id)->where('target_id', $w)->whereNull('deleted_at')->count());
        $this->assertNotNull(DB::table('packs')->where('id', $stale)->value('deleted_at'), 'the ended row is replaced, not kept beside it');
    }

public function test_E_other_users_packs_cannot_be_worn_taken_off_or_sent(): void
    {
        $a = $this->makeUser(['coin_balance' => 1000]); $m = $this->makeUser(['coin_balance' => 0]);
        $w = $this->ware();
        Sanctum::actingAs($a);
        $this->postJson('/api/mall/buy', ['ware_id' => $w])->assertOk();
        $pid = (int) DB::table('packs')->where('user_id', $a->id)->value('id');
        $before = (array) DB::table('packs')->where('id', $pid)->first();
        Sanctum::actingAs($m);
        $this->postJson('/api/user_info/use_pack_item', ['item_id' => $pid])->assertStatus(400);
        $this->postJson('/api/user_info/takeOff', ['type' => 1, 'item_id' => $pid])->assertStatus(404);
        $this->postJson('/api/send_pack', ['pack_id' => $pid, 'to_user_id' => $m->id])->assertStatus(404);
        $this->assertEquals($before, (array) DB::table('packs')->where('id', $pid)->first());
    }

    public function test_F_duration_starts_at_first_wear_and_rewear_does_not_renew(): void
    {
        $u = $this->makeUser(['coin_balance' => 10000]); $w = $this->ware();
        Sanctum::actingAs($u);
        $this->postJson('/api/mall/buy', ['ware_id' => $w])->assertOk();
        $p = DB::table('packs')->where('user_id', $u->id)->first();
        $this->assertNull($p->expire);
        $this->postJson('/api/user_info/use_pack_item', ['item_id' => $p->id])->assertOk();
        $e1 = (int) DB::table('packs')->where('id', $p->id)->value('expire');
        $this->assertEqualsWithDelta(time() + 7 * 86400, $e1, 5);
        // time passes 3 days
        DB::table('packs')->where('id', $p->id)->update(['expire' => $e1 - 3 * 86400]);
        $e2 = $e1 - 3 * 86400;
        $this->postJson('/api/user_info/takeOff', ['type' => 1, 'item_id' => $p->id])->assertOk();
        $this->postJson('/api/user_info/use_pack_item', ['item_id' => $p->id])->assertOk();
        $this->assertSame($e2, (int) DB::table('packs')->where('id', $p->id)->value('expire'), 'wear/takeoff/wear renewed the clock');
        // a second purchase extends from the current end
        $rr = $this->postJson('/api/mall/buy', ['ware_id' => $w], ['Idempotency-Key' => uniqid('k')]);
        $rr->assertOk();
        $this->assertSame($e2 + 7 * 86400, (int) DB::table('packs')->where('id', $p->id)->value('expire'));
        $this->assertSame(1, DB::table('packs')->where('user_id', $u->id)->count());
    }

    public function test_G_disabled_unsold_and_stopped_kind_are_refused(): void
    {
        $u = $this->makeUser(['coin_balance' => 10000]); Sanctum::actingAs($u);
        $off = $this->ware(['enable' => 0]);
        $notForSale = $this->ware(['get_type' => 2]);
        $vipOwned = $this->ware(['get_type' => 1]);
        foreach ([$off, $notForSale, $vipOwned] as $w) {
            $this->postJson('/api/mall/buy', ['ware_id' => $w])->assertStatus(404);
        }
        \Modules\Mall\Services\StoreTypes::save([4, 5, 6, 12, 7, 28], [5, 6, 12, 7, 28]);   // 4 closed
        $w4 = $this->ware();
        $this->postJson('/api/mall/buy', ['ware_id' => $w4])->assertStatus(422);
        $other = $this->makeUser();
        $this->postJson('/api/mall/send', ['ware_id' => $w4, 'to_id' => $other->id])->assertStatus(422);
        $this->assertSame(10000, $this->bal($u->id));
    }

    public function test_H_a_kind_the_store_does_not_know_is_not_sold_or_gifted(): void
    {
        $u = $this->makeUser(['coin_balance' => 10000]); $other = $this->makeUser(); Sanctum::actingAs($u);
        $w = $this->ware(['type' => 99]);
        $this->postJson('/api/mall/buy', ['ware_id' => $w])->assertStatus(422);
        $this->postJson('/api/mall/send', ['ware_id' => $w, 'to_id' => $other->id])->assertStatus(422);
        $this->assertSame(10000, $this->bal($u->id));
        $this->assertSame(0, DB::table('packs')->where('target_id', $w)->count());
    }

public function test_I_a_failing_delivery_gives_the_coins_back(): void
    {
        $u = $this->makeUser(['coin_balance' => 1000]); $w = $this->ware();
        Sanctum::actingAs($u);
        Event::listen('eloquent.creating: ' . \Modules\Mall\Models\Pack::class, function () { throw new \RuntimeException('boom'); });
        $r = $this->postJson('/api/mall/buy', ['ware_id' => $w]);
        $this->assertNotSame(200, $r->getStatusCode());
        $this->assertSame(1000, $this->bal($u->id), 'charged without delivery');
        $this->assertSame(0, DB::table('packs')->where('user_id', $u->id)->count());
    }

    public function test_J_gift_charges_the_sender_only_and_delivers_to_receiver_once(): void
    {
        $s = $this->makeUser(['coin_balance' => 1000]); $r = $this->makeUser(['coin_balance' => 500]); $w = $this->ware();
        Sanctum::actingAs($s);
        $this->postJson('/api/mall/send', ['ware_id' => $w, 'to_id' => $r->id, 'qty' => 2])->assertOk();
        $this->assertSame(800, $this->bal($s->id)); $this->assertSame(500, $this->bal($r->id));
        $this->assertSame(1, DB::table('packs')->where('user_id', $r->id)->count());
        $this->assertSame(0, DB::table('packs')->where('user_id', $s->id)->count());
    }

    public function test_K_negative_or_fraction_price_rows_do_not_pay_the_buyer(): void
    {
        // the column is unsigned: a negative cannot exist; a zero price is refused by the wallet call (amount must be positive)
        $u = $this->makeUser(['coin_balance' => 1000]); $w = $this->ware(['price' => 0]);
        Sanctum::actingAs($u);
        $r = $this->postJson('/api/mall/buy', ['ware_id' => $w]);
        $this->assertSame(1000, $this->bal($u->id));
    }

    private function packFor(int $uid, int $w, array $o = []): int
    {
        return (int) DB::table('packs')->insertGetId($o + ['user_id' => $uid, 'type' => 4, 'get_type' => 4, 'target_id' => $w, 'num' => 1, 'is_read' => 1,
            'is_used' => 0, 'using' => 0, 'use_num' => 1, 'price' => 100, 'days' => 7, 'expire' => null, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_L_a_started_or_worn_or_vip_pack_cannot_be_sent(): void
    {
        $a = $this->makeUser(); $b = $this->makeUser(); $w = $this->ware();
        Sanctum::actingAs($a);
        $running = $this->packFor($a->id, $w, ['expire' => time() + 86400, 'using' => 1]);
        $worn = $this->packFor($a->id, $w, ['is_used' => 1]);
        $vip = $this->packFor($a->id, $w, ['vip_user_id' => 5]);
        $usedOnce = $this->packFor($a->id, $w, ['using' => 1]);
        foreach ([$running, $worn, $vip, $usedOnce] as $pid) {
            $this->postJson('/api/send_pack', ['pack_id' => $pid, 'to_user_id' => $b->id])->assertStatus(404);
            $this->assertSame($a->id, (int) DB::table('packs')->where('id', $pid)->value('user_id'));
        }
    }

    public function test_M_a_ware_with_no_duration_is_not_sold_and_nothing_is_charged(): void
    {
        $u = $this->makeUser(['coin_balance' => 1000]); Sanctum::actingAs($u);
        foreach ([0, null] as $e) {
            $w = $this->ware(['expire' => $e]);
            $this->postJson('/api/mall/buy', ['ware_id' => $w], ['Idempotency-Key' => uniqid('k')])->assertStatus(404);
        }
        $this->assertSame(1000, $this->bal($u->id));
        $this->assertSame(0, DB::table('packs')->where('user_id', $u->id)->count());
    }

    public function test_N_a_permanent_holder_cannot_be_bought_or_gifted_onto(): void
    {
        $u = $this->makeUser(['coin_balance' => 1000]); $s = $this->makeUser(['coin_balance' => 1000]); $w = $this->ware();
        $this->packFor($u->id, $w, ['expire' => 0, 'using' => 1, 'is_used' => 1]);
        Sanctum::actingAs($u);
        $this->postJson('/api/mall/buy', ['ware_id' => $w])->assertStatus(405);
        Sanctum::actingAs($s);
        $this->postJson('/api/mall/send', ['ware_id' => $w, 'to_id' => $u->id])->assertStatus(405);
        $this->assertSame(1000, $this->bal($u->id)); $this->assertSame(1000, $this->bal($s->id));
    }

    public function test_O_an_ended_pack_cannot_be_worn_and_a_huge_gift_quantity_is_refused(): void
    {
        $u = $this->makeUser(['coin_balance' => 10000000]); $w = $this->ware();
        $p = $this->packFor($u->id, $w, ['expire' => time() - 10, 'using' => 1]);
        Sanctum::actingAs($u);
        $this->postJson('/api/user_info/use_pack_item', ['item_id' => $p])->assertStatus(400);
        $this->assertNull(DB::table('users')->where('id', $u->id)->value('dress_1'));
        foreach ([100000, 9223372036854775807, '9223372036854775807'] as $q) {
            $r = $this->postJson('/api/mall/buy', ['ware_id' => $this->ware(), 'qty' => $q], ['Idempotency-Key' => uniqid('k')]);
            $this->assertNotSame(200, $r->getStatusCode(), 'qty ' . $q);
        }
        $this->assertSame(10000000, $this->bal($u->id));
    }

    public function test_P_gift_to_a_missing_or_garbage_receiver_charges_nothing(): void
    {
        $u = $this->makeUser(['coin_balance' => 1000]); $w = $this->ware(); Sanctum::actingAs($u);
        foreach ([99999999, 'abc', [1], '12abc', 0, -1] as $to) {
            $r = $this->postJson('/api/mall/send', ['ware_id' => $w, 'to_id' => $to], ['Idempotency-Key' => uniqid('k')]);
            $this->assertNotSame(200, $r->getStatusCode(), json_encode($to));
        }
        $this->assertSame(1000, $this->bal($u->id));
    }

    private function card(array $o = []): int
    {
        return (int) DB::table('wares')->insertGetId($o + ['name' => 'MQSEAT-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 100, 'get_type' => 100,
            'price' => 300, 'expire' => 30, 'num' => 6, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_Q_a_stopped_or_prize_only_seat_card_is_not_sold(): void
    {
        $u = $this->makeUser(['coin_balance' => 1000]);
        foreach ([['enable' => 0], ['get_type' => 7], ['enable' => 0, 'get_type' => 7]] as $o) {
            $this->assertSame(\Modules\Mall\Contracts\SeatCards::NO_SUCH_PRODUCT, app(\Modules\Mall\Contracts\SeatCards::class)->sell($u, $this->card($o))['result']);
        }
        $this->assertSame(1000, $this->bal($u->id));
        $this->assertSame(0, DB::table('packs')->where('user_id', $u->id)->count());
    }

    public function test_R_a_free_seat_card_is_refused_not_thrown(): void
    {
        $u = $this->makeUser(['coin_balance' => 1000]);
        $this->assertSame(\Modules\Mall\Contracts\SeatCards::NO_SUCH_PRODUCT, app(\Modules\Mall\Contracts\SeatCards::class)->sell($u, $this->card(['price' => 0]))['result']);
        $this->assertSame(1000, $this->bal($u->id));
    }

    public function test_R2_a_card_on_sale_is_sold(): void
    {
        $u = $this->makeUser(['coin_balance' => 1000]);
        foreach ([100, 4, 6] as $getType) {
            $this->assertSame(\Modules\Mall\Contracts\SeatCards::SOLD, app(\Modules\Mall\Contracts\SeatCards::class)->sell($u, $this->card(['get_type' => $getType]))['result']);
        }
        $this->assertSame(100, $this->bal($u->id));
    }

    public function test_T_a_send_that_lost_the_race_cannot_take_the_pack_from_its_new_holder(): void
    {
        $a = $this->makeUser(); $b = $this->makeUser(); $d = $this->makeUser(); $w = $this->ware();
        $pid = $this->packFor($a->id, $w);
        $moved = false;
        // the other send of the same pack commits between this request's first read of it and its locked read: the pack is B's by then
        \Modules\Mall\Models\Pack::retrieved(function ($pack) use (&$moved, $pid, $b) {
            if (! $moved && (int) $pack->id === $pid) {
                $moved = true;
                DB::table('packs')->where('id', $pid)->update(['user_id' => $b->id]);
            }
        });
        Sanctum::actingAs($a);
        $this->postJson('/api/send_pack', ['pack_id' => $pid, 'to_user_id' => $d->id])->assertStatus(404);
        $this->assertTrue($moved, 'the race was staged');
        $this->assertSame($b->id, (int) DB::table('packs')->where('id', $pid)->value('user_id'), 'the pack stayed with the user it was just given to');
    }
}
