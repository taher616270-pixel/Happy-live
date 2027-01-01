<?php

namespace Modules\Vip\Tests\Feature\WithStore\Store;

use App\Facades\CustomNotification;
use App\Helpers\UserCommon;
use Modules\Mall\Models\Pack;
use App\Models\User;
use Modules\Mall\Models\Ware;
use App\Support\FeatureCalls;
use Modules\Mall\Support\Packs\PackGrant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\Mall\Services\EloquentPackGrant;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * W6 U2 (#1270 pattern): the grant engine moved from UserCommon into the store runs on REAL rows. Every case goes through the base's
 * UserCommon::add*ToUser (the ~125 callers' door) and reads the packs table afterwards; the closures the base asks of the store
 * (inventory.has_in_pack / pack_query / ware_field / pack_get / ware_type_options) are asked the way the base asks them.
 */
class StorePackGrantRealRowsTest extends RegressionTestCase
{
    use \Modules\Vip\Tests\Support\RequiresTheStore;

    protected array $needsFeatures = ['Vip'];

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
    }

    private function ware(int $type, ?int $expire = 7, array $x = []): Ware
    {
        return Ware::findOrFail((int) DB::table('wares')->insertGetId($x + [
            'name' => 'W6U2-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type, 'get_type' => 4, 'price' => 100,
            'expire' => $expire, 'num' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    private function packs(User $user, Ware $ware)
    {
        return DB::table('packs')->where('user_id', $user->id)->where('target_id', $ware->id)->get();
    }

    public function test_the_store_binds_the_real_grant_over_the_null_one(): void
    {
        $this->assertInstanceOf(EloquentPackGrant::class, app(PackGrant::class));
    }

    public function test_a_grant_with_no_days_takes_the_products_own_duration_and_writes_the_row(): void
    {
        $user = $this->makeUser();
        $ware = $this->ware(5, 7);

        $this->assertNotFalse(app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $ware, 0, null, 'w6-test', 0));

        $row = $this->packs($user, $ware)->sole();
        $this->assertSame(7, (int) $row->days, 'expire 0 means the product default');
        $this->assertSame('w6-test', $row->receive_type);
        $this->assertSame((int) $ware->type, (int) $row->type);
        $this->assertSame(1, (int) $row->num);
    }

    public function test_a_reward_with_its_own_days_keeps_them_and_a_product_with_no_duration_is_skipped(): void
    {
        $user = $this->makeUser();
        $ware = $this->ware(5, 7);
        $broken = $this->ware(6, null);

        app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $ware, 3, null, null, 0);
        $this->assertFalse(app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $broken, 0, null, null, 0));

        $this->assertSame(3, (int) $this->packs($user, $ware)->sole()->days);
        $this->assertSame(0, $this->packs($user, $broken)->count(), 'no duration anywhere: no row');
        $this->assertSame('not-sending', $this->packs($user, $ware)->sole()->receive_type);
    }

    public function test_the_same_product_given_again_adds_days_to_the_one_pack(): void
    {
        $user = $this->makeUser();
        $ware = $this->ware(5, 7);

        app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $ware, 0, null, null, 0);
        app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $ware, 0, null, null, 0);

        $row = $this->packs($user, $ware)->sole();
        $this->assertSame(14, (int) $row->days, 'an unstarted pack gets more days');
        $this->assertSame(2, (int) $row->num);
    }

    public function test_a_couple_card_is_granted_and_one_with_a_bad_number_is_skipped(): void
    {
        $user = $this->makeUser();
        $good = $this->ware(100, 30, ['num' => 3]);
        $bad = $this->ware(100, 30, ['num' => 4]);

        $this->assertNotFalse(app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $good, 0, null, null, 0));
        $this->assertFalse(app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $bad, 0, null, null, 0));

        $this->assertSame(1, $this->packs($user, $good)->count());
        $this->assertSame(0, $this->packs($user, $bad)->count());
    }

    public function test_a_grant_that_asks_to_be_worn_is_worn_and_the_one_before_it_comes_off(): void
    {
        $user = $this->makeUser();
        $old = $this->ware(4, 7);
        $new = $this->ware(4, 7);

        app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $old, 0, null, null, 0, ['is_used' => 1, 'expire' => time() + 86400]);
        app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $new, 0, null, null, 0, ['is_used' => 1, 'expire' => time() + 86400]);

        $this->assertSame([0, 1], [(int) $this->packs($user, $old)->sole()->is_used, (int) $this->packs($user, $new)->sole()->is_used]);
    }

    public function test_the_event_grant_writes_its_row_and_can_be_taken_back_and_another_grant_is_untouched(): void
    {
        $user = $this->makeUser();
        $event = $this->ware(5, 7);
        $other = $this->ware(6, 9);

        $this->assertTrue(app(\Modules\Mall\Support\Packs\PackGrant::class)->addEvintsWareToUser($user, $event, 4, null, 'w6-event'));
        $this->assertTrue(app(\Modules\Mall\Support\Packs\PackGrant::class)->addEvintsWareToUser($user, $other, 9, null, 'w6-other'));

        $e = $this->packs($user, $event)->sole();
        $this->assertSame([4, 'w6-event'], [(int) $e->days, $e->receive_type]);
        $b = $this->packs($user, $other)->sole();
        $this->assertSame([9, 'w6-other'], [(int) $b->days, $b->receive_type]);

        app(\Modules\Mall\Support\Packs\PackGrant::class)->removeEventsWareFromUser($user, $event->id, 'w6-event', (int) $event->type);
        $this->assertSame(0, Pack::query()->where('user_id', $user->id)->where('target_id', $event->id)->count());
        $this->assertSame(1, $this->packs($user, $other)->count(), 'another grant of the user is untouched');
    }

    public function test_the_closures_the_base_asks_of_the_store_answer_from_the_packs_table(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();
        $ware = $this->ware(5, 7, ['img2' => 'wares/w6u2.png']);
        app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $ware, 0, null, null, 0, ['is_used' => 1, 'expire' => time() + 86400]);
        $off = $this->ware(6, 7);
        app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $off, 0, null, null, 0);
        // an unstarted pack (expire NULL) is not live; this one is running but switched off
        DB::table('packs')->where('user_id', $user->id)->where('target_id', $off->id)->update(['expire' => time() + 86400, 'is_used' => 0]);
        $expired = $this->ware(7, 7);
        app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $expired, 0, null, null, 0);
        DB::table('packs')->where('user_id', $user->id)->where('target_id', $expired->id)->update(['expire' => time() - 100, 'is_used' => 1]);

        // has_in_pack: owned (+ worn when asked), nobody else's, and an expired pack is not held
        $this->assertTrue(\App\Support\FeatureCalls::call('mall.has_in_pack', false, $user->id, 5, true));
        $this->assertFalse(\App\Support\FeatureCalls::call('mall.has_in_pack', false, $user->id, 6, true), 'owned but not worn');
        $this->assertTrue(\App\Support\FeatureCalls::call('mall.has_in_pack', false, $user->id, 6, false));
        $this->assertFalse(\App\Support\FeatureCalls::call('mall.has_in_pack', false, $other->id, 5, false));
        $this->assertFalse(\App\Support\FeatureCalls::call('mall.has_in_pack', false, $user->id, 7, false), 'an expired pack is not held');

        // pack_query: a real builder the caller keeps chaining
        $query = \App\Support\UserPayload::value(null, 'pack_query', $user->id, null, ['type' => 5]);
        $this->assertTrue($query->where('is_used', 1)->exists());
        $this->assertFalse(\App\Support\UserPayload::value(null, 'pack_query', $user->id, null, ['type' => 7])->exists());

        // ware_field: a column of the ware, only when it is of that type
        $this->assertSame('wares/w6u2.png', \App\Support\UserPayload::value(null, 'ware_field', $ware->id, null, ['type' => 5, 'field' => 'img2']));
        $this->assertNull(\App\Support\UserPayload::value(null, 'ware_field', $ware->id, null, ['type' => 6, 'field' => 'img2']));

        // pack_get: a worn pack of a plain type
        $this->assertTrue(\App\Support\UserPayload::value(null, 'pack_worn', $user->id, false, ['key' => 5]));
        $this->assertFalse(\App\Support\UserPayload::value(null, 'pack_worn', $user->id, false, ['key' => 6]), 'not worn');
        $this->assertFalse(\App\Support\UserPayload::value(null, 'pack_worn', $other->id, false, ['key' => 5]));

        // ware_type_options: id => translated name, only the ids asked
        $this->assertSame([4, 5], array_keys(\App\Support\UserPayload::value(null, 'ware_type_options', null, [], ['ids' => [4, 5]])));
    }

    public function test_a_behaviour_type_is_asked_of_the_privilege_gate_not_of_a_pack(): void
    {
        $user = $this->makeUser();
        $behaviour = \Modules\Mall\Enums\WareType::behaviourTypes()[0];
        $ware = $this->ware($behaviour, 7);
        DB::table('packs')->insert([
            'user_id' => $user->id, 'type' => $behaviour, 'get_type' => 4, 'target_id' => $ware->id, 'num' => 1, 'days' => 7, 'expire' => 0,
            'is_used' => 1, 'using' => 0, 'use_num' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $gate = \Modules\Vip\Services\PrivilegeGate::make()->hasForId($user->id, $behaviour);

        $this->assertSame($gate, \App\Support\UserPayload::value(null, 'pack_worn', $user->id, false, ['key' => $behaviour]));
        $this->assertSame($gate, \App\Support\FeatureCalls::call('mall.has_in_pack', false, $user->id, $behaviour, true));
    }
}
