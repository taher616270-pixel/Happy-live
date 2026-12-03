<?php

namespace Modules\Mall\Tests\Feature;

use Modules\Mall\Services\BagDelivery;
use App\Exceptions\InvalidDurationException;
use Modules\Mall\Exceptions\PackChangedDuringPurchaseException;
use App\Facades\CustomNotification;
use Modules\Mall\Models\Pack;
use Modules\Mall\Models\Ware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\Mall\Services\MallService;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * Owner decision 2026-10-16: the store SELLS and hands what it sold to the bag, and no further. The store never reads or writes a pack;
 * the pack rules of a purchase live in Modules\Mall\Services\BagDelivery.
 *
 * Drives the delivery against the real tables, state by state (nothing held, an unopened pack, a running one, a permanent one, an expired
 * one, the ceiling) - the rules MallService used to carry.
 */
class BagDeliveryPortTest extends RegressionTestCase
{
    use \Modules\Mall\Tests\Support\OpensTheWallet;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Http::fake();
        CustomNotification::spy();
        DB::table('app_features')->updateOrInsert(['slug' => 'mall'], ['status' => 1]);
        $this->openTheWallet();
    }

    private function bag(): BagDelivery
    {
        return app(BagDelivery::class);
    }

    private function ware(int $expire = 7, int $type = 4, int $price = 100): Ware
    {
        return Ware::query()->create([
            'name' => 'QA-bag-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type, 'get_type' => 4,
            'price' => $price, 'expire' => $expire, 'num' => 1,
        ]);
    }

    private function hold(int $userId, Ware $ware, array $attributes = []): Pack
    {
        if (($attributes['expire'] ?? null) === 0) {
            // a pack held for good is not something Pack::creating lets the app write (a grant of a permanent item): it is only ever old data
            $id = DB::table('packs')->insertGetId($attributes + [
                'user_id' => $userId, 'type' => $ware->type, 'get_type' => 4, 'target_id' => $ware->id, 'num' => 1, 'is_read' => 1,
                'use_num' => 1, 'days' => 7, 'price' => 100, 'receive_type' => 'buy-ware', 'created_at' => now(), 'updated_at' => now(),
            ]);

            return Pack::query()->findOrFail($id);
        }

        return Pack::query()->create($attributes + [
            'user_id' => $userId, 'type' => $ware->type, 'get_type' => 4, 'target_id' => $ware->id, 'num' => 1,
            'is_read' => 1, 'use_num' => 1, 'days' => 7, 'price' => 100, 'receive_type' => 'buy-ware',
        ]);
    }

    private function deliver(int $owner, Ware $ware, int $qty = 1, ?int $sender = null): int
    {
        return $this->bag()->transaction($ware, fn () => $this->bag()->deliver($owner, $ware, $qty, 100 * $qty, $sender === null ? 'buy-ware' : 'send-ware', $sender));
    }

    public function test_nothing_held_a_new_unopened_pack_is_written_and_its_id_returned(): void
    {
        $user = $this->makeUser();
        $ware = $this->ware(7);

        $this->assertTrue($this->bag()->accepts($user->id, $ware, 3));
        $id = $this->deliver($user->id, $ware, 3);

        $pack = Pack::query()->findOrFail($id);
        $this->assertSame($user->id, (int) $pack->user_id);
        $this->assertSame(3, (int) $pack->num);
        $this->assertSame(21, (int) $pack->days, 'units x the product\'s own days');
        $this->assertNull($pack->expire, 'the clock starts at the first use, not at the purchase');
        $this->assertSame('buy-ware', $pack->receive_type);
        $this->assertSame(300, (int) $pack->price);
        $this->assertNull($pack->sender_id);
    }

    public function test_a_gift_records_its_sender_and_a_receive_type_of_its_own(): void
    {
        $sender = $this->makeUser();
        $receiver = $this->makeUser();
        $ware = $this->ware(7);

        $pack = Pack::query()->findOrFail($this->deliver($receiver->id, $ware, 1, $sender->id));

        $this->assertSame($receiver->id, (int) $pack->user_id);
        $this->assertSame($sender->id, (int) $pack->sender_id);
        $this->assertSame('send-ware', $pack->receive_type);
        $this->assertNull($pack->expire);
    }

    public function test_an_unopened_pack_gets_the_units_added_to_its_days(): void
    {
        $user = $this->makeUser();
        $ware = $this->ware(7);
        $held = $this->hold($user->id, $ware, ['days' => 7, 'expire' => null]);

        $id = $this->deliver($user->id, $ware, 2);

        $this->assertSame((int) $held->id, $id, 'the same row: no second pack of the same ware');
        $pack = Pack::query()->findOrFail($id);
        $this->assertSame(21, (int) $pack->days);
        $this->assertSame(3, (int) $pack->num);
        $this->assertSame(300, (int) $pack->price);
        $this->assertNull($pack->expire);
        $this->assertSame(1, Pack::query()->where('user_id', $user->id)->where('target_id', $ware->id)->count());
    }

    public function test_a_running_pack_gets_a_later_end(): void
    {
        $user = $this->makeUser();
        $ware = $this->ware(7);
        $end = now()->addDays(3)->timestamp;
        $held = $this->hold($user->id, $ware, ['expire' => $end]);

        $id = $this->deliver($user->id, $ware, 2);

        $this->assertSame((int) $held->id, $id);
        $this->assertSame($end + 14 * 86400, (int) Pack::query()->findOrFail($id)->expire);
        $this->assertSame(3, (int) Pack::query()->findOrFail($id)->num);
    }

    public function test_a_pack_held_for_good_is_refused_and_so_is_a_ware_with_no_end_over_a_running_one(): void
    {
        $user = $this->makeUser();
        $ware = $this->ware(7);
        $this->hold($user->id, $ware, ['expire' => 0]);

        $this->assertFalse($this->bag()->accepts($user->id, $ware, 1), 'held for good: nothing to add');
        $this->expectException(InvalidDurationException::class);
        $this->deliver($user->id, $ware, 1);
    }

    public function test_a_purchase_that_would_pass_the_ceiling_is_refused_before_and_inside(): void
    {
        $user = $this->makeUser();
        $ware = $this->ware(7);
        $this->hold($user->id, $ware, ['expire' => now()->addDays(3)->timestamp]);

        $this->assertFalse($this->bag()->accepts($user->id, $ware, 100000), 'the plain read says no');
        $this->expectException(InvalidDurationException::class);
        $this->deliver($user->id, $ware, 100000);
    }

    public function test_an_expired_pack_is_replaced_by_a_new_one(): void
    {
        $user = $this->makeUser();
        $ware = $this->ware(7);
        $old = $this->hold($user->id, $ware, ['expire' => now()->subDay()->timestamp, 'num' => 9]);

        $this->assertTrue($this->bag()->accepts($user->id, $ware, 1));
        $id = $this->deliver($user->id, $ware, 1);

        $this->assertNotSame((int) $old->id, $id);
        $this->assertNull(Pack::query()->find($old->id), 'the stale row is gone');
        $this->assertSame(1, (int) Pack::query()->findOrFail($id)->num);
        $this->assertSame(1, Pack::query()->where('user_id', $user->id)->where('target_id', $ware->id)->count());
    }

    public function test_a_vips_own_row_is_never_the_pack_the_user_holds(): void
    {
        $user = $this->makeUser();
        $ware = $this->ware(7);
        $vipRow = $this->hold($user->id, $ware, ['expire' => 0, 'vip_user_id' => 1]);

        $this->assertTrue($this->bag()->accepts($user->id, $ware, 1));
        $id = $this->deliver($user->id, $ware, 1);

        $this->assertNotSame((int) $vipRow->id, $id);
        $this->assertSame(0, (int) $vipRow->fresh()->expire, 'the VIP row is untouched');
    }

    public function test_a_pack_that_changes_between_the_read_and_the_lock_is_a_refusal_not_a_wrong_write(): void
    {
        $user = $this->makeUser();
        $ware = $this->ware(7);
        $held = $this->hold($user->id, $ware, ['days' => 7, 'expire' => null]);

        // the pack becomes a running one right after the plain read the decision is made from, before the bag locks it
        $changed = false;
        DB::listen(function ($query) use (&$changed, $held) {
            if (! $changed && str_contains($query->sql, 'from `packs`') && ! str_contains($query->sql, 'for update')) {
                $changed = true;
                DB::table('packs')->where('id', $held->id)->update(['expire' => now()->addDays(2)->timestamp]);
            }
        });

        $this->expectException(PackChangedDuringPurchaseException::class);
        $this->deliver($user->id, $ware, 1);
    }

    public function test_a_refusal_of_the_bag_rolls_the_coins_back_with_it(): void
    {
        $buyer = $this->makeUser(['coin_balance' => 100000]);
        $ware = $this->ware(7);
        // the plain read said yes (nothing held); a parallel grant then gives the buyer the item for good, before the bag delivers
        $granted = false;
        DB::listen(function ($query) use (&$granted, $buyer, $ware) {
            if (! $granted && str_contains($query->sql, 'from `packs`') && ! str_contains($query->sql, 'for update')) {
                $granted = true;
                DB::table('packs')->insert([
                    'user_id' => $buyer->id, 'type' => $ware->type, 'get_type' => 4, 'target_id' => $ware->id, 'num' => 1, 'is_read' => 1,
                    'use_num' => 1, 'days' => 7, 'expire' => 0, 'price' => 0, 'receive_type' => 'not-sending', 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });

        $response = app(MallService::class)->buyWares($buyer, $ware->id, 1);

        $this->assertSame(405, $response->getStatusCode());
        $this->assertSame(100000, (int) DB::table('users')->where('id', $buyer->id)->value('coin_balance'), 'the debit was inside the same transaction: it is rolled back');
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $buyer->id)->count(), 'and so is the ledger line');
    }
}
