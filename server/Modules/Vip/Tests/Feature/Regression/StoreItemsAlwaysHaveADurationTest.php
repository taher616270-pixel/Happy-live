<?php

namespace Modules\Vip\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;
use App\Exceptions\InvalidDurationException;
use App\Facades\CustomNotification;
use App\Helpers\UserCommon;
use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\Admin;
use Modules\Mall\Models\Pack;
use App\Models\User;
use Modules\Mall\Models\Ware;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Modules\Vip\Entities\OVip;
use Modules\Vip\Entities\UserVip;
use Modules\Vip\Helpers\VipCommon;

/**
 * voice-room/meow-live-backend#420: a store item or package a user holds has a
 * finite, positive duration. Owner, 2026-10-01, looking at user 46's package
 * tab on the demo: paid avatar frames, expiry shown as infinity.
 *
 * Two different things print that sign and this file pins both:
 *  - a pack whose clock has not started (expire NULL, days = N) - the panel
 *    printed infinity for it although it has N days;
 *  - a pack that really has no end (days 0/NULL, or expire 0) - minted by a
 *    ware with expire 0/NULL being bought, sent, dedicated or rewarded, and by
 *    an admin form that FORCED expire = 0 for every "purchase" item.
 *
 * Every test generates the broken shape (a ware with no duration, a reward
 * with 0 days, a request that asks for 0 / 9999 days) and asserts what the
 * database ends up holding.
 */
class StoreItemsAlwaysHaveADurationTest extends RegressionTestCase
{
    use \Modules\Vip\Tests\Support\RegistersLegacyKinds;

    use \Modules\Vip\Tests\Support\RequiresTheStore;

    /** the store's tests: skipped by name where the store is not installed; the rest run on the VIP alone */
    protected array $storeTests = [
        'test_a_bought_pack_carries_the_products_days_not_the_requests',
        'test_a_reward_for_a_ware_with_no_duration_anywhere_grants_nothing',
        'test_a_reward_with_real_days_keeps_them',
        'test_a_reward_with_zero_days_gets_the_products_duration_not_forever',
        'test_a_sent_pack_carries_the_products_days',
        'test_a_vip_with_days_grants_its_ware_for_exactly_the_vip_time',
        'test_an_event_reward_for_a_ware_with_no_duration_is_skipped_not_thrown',
        'test_an_event_reward_with_zero_days_gets_the_products_duration',
        'test_the_pack_free_route_lowers_an_unstarted_pack_instead_of_raising_it',
        'test_the_package_tab_tells_an_unstarted_pack_from_a_permanent_one',
        'test_the_panel_dedicate_refuses_a_ware_with_no_duration',
        'test_the_panel_dedicate_with_blank_days_takes_the_products_duration',
        'test_the_product_forms_still_save_a_product_with_a_duration',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['wares', 'packs', 'o_vips', 'users_vips', 'vip_privileges', 'admin_users'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in the test DB.");
            }
        }

        Queue::fake();
        Http::fake(['*' => Http::response([], 200)]);
        CustomNotification::spy();
        Storage::fake(\App\Helpers\Common::webDisk());

        \App\Facades\RedisService::swap(new class {
            public function __call($method, $arguments)
            {
                return null;
            }
        });

        DB::table('app_features')->updateOrInsert(['slug' => 'mall'], ['status' => 1]);

        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
    }

    // ---------------------------------------------------------------- fixtures

    /** A product row straight into the table: the shape the demo already holds. */
    private function rawWare(?int $expire, array $extra = []): Ware
    {
        $id = (int) DB::table('wares')->insertGetId(array_merge([
            'name' => 'QA-420-WARE-' . uniqid(), 'enable' => 1, 'level' => 0,
            'exp' => 0, 'type' => 4, 'get_type' => 4, 'price' => 100,
            'expire' => $expire, 'num' => 1, 'created_at' => now(), 'updated_at' => now(),
        ], $extra));

        return Ware::findOrFail($id);
    }

    private function packsOf(int $userId, int $wareId)
    {
        return DB::table('packs')->where('user_id', $userId)->where('target_id', $wareId)->get();
    }

    private function balance(int $userId): int
    {
        return (int) DB::table('users')->where('id', $userId)->value('coin_balance');
    }

    private function panelAdmin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'qa_420_' . uniqid(), 'password' => bcrypt('qa-420'), 'name' => 'QA 420',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator', 'type' => 'admin']),
            'user_id' => $id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Admin::find($id);
    }

    private function press(Admin $admin, string $action, array $payload): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($admin, 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/admin/_handle_action_', array_merge(['_action' => str_replace(chr(92), '_', $action)], $payload));
    }

    // -------------------------------------------------- 1. mall: buy (the API)

    public function test_buying_a_ware_that_has_no_duration_is_refused_and_charges_nothing(): void
    {
        foreach ([0, null] as $broken) {
            $buyer = $this->makeUser(['coin_balance' => 100000]);
            Sanctum::actingAs($buyer);
            $ware = $this->rawWare($broken);

            $this->postJson('/api/mall/buy', ['ware_id' => $ware->id, 'qty' => 1])->assertStatus(404);

            $this->assertCount(0, $this->packsOf($buyer->id, $ware->id), 'ware.expire=' . json_encode($broken) . ' must not become a pack');
            $this->assertSame(100000, $this->balance($buyer->id), 'a refused purchase must not charge');
        }
    }

    public function test_a_bought_pack_carries_the_products_days_not_the_requests(): void
    {
        $buyer = $this->makeUser(['coin_balance' => 100000]);
        Sanctum::actingAs($buyer);
        $ware = $this->rawWare(7);

        $this->postJson('/api/mall/buy', ['ware_id' => $ware->id, 'qty' => 1, 'days' => 9999, 'expire' => 0])->assertStatus(200);

        $pack = $this->packsOf($buyer->id, $ware->id)->first();
        $this->assertNotNull($pack);
        $this->assertSame(7, (int) $pack->days, 'the duration comes from the product row');
        $this->assertNull($pack->expire, 'a bought pack has not started: expire stays NULL until first use');
        $this->assertSame(100000 - 100, $this->balance($buyer->id));
    }

    // --------------------------------------------- 2. mall: send (gift a user)

    public function test_sending_a_ware_that_has_no_duration_is_refused_and_charges_nothing(): void
    {
        foreach ([0, null] as $broken) {
            $sender = $this->makeUser(['coin_balance' => 100000]);
            $receiver = $this->makeUser(['coin_balance' => 0]);
            Sanctum::actingAs($sender);
            $ware = $this->rawWare($broken);

            $this->postJson('/api/mall/send', ['ware_id' => $ware->id, 'to_id' => $receiver->id, 'qty' => 1])->assertStatus(404);

            $this->assertCount(0, $this->packsOf($receiver->id, $ware->id));
            $this->assertSame(100000, $this->balance($sender->id));
        }
    }

    public function test_a_sent_pack_carries_the_products_days(): void
    {
        $sender = $this->makeUser(['coin_balance' => 100000]);
        $receiver = $this->makeUser(['coin_balance' => 0]);
        Sanctum::actingAs($sender);
        $ware = $this->rawWare(5);

        $this->postJson('/api/mall/send', ['ware_id' => $ware->id, 'to_id' => $receiver->id, 'qty' => 1, 'days' => 0])->assertStatus(200);

        $this->assertSame(5, (int) $this->packsOf($receiver->id, $ware->id)->first()->days);
    }

    // ------------------------------ 3. rewards: app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser(...)

    public function test_a_reward_with_zero_days_gets_the_products_duration_not_forever(): void
    {
        $user = $this->makeUser();
        $ware = $this->rawWare(5);

        // #465: the grants of one product add to ONE pack, so each unusable day count must add the product's 5 days
        $days = [];
        foreach ([0, null, -4, 'abc', 99999999] as $badRewardDays) {
            app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $ware, $badRewardDays, null, 'qa-420', 0);
            $packs = $this->packsOf($user->id, $ware->id);
            $this->assertCount(1, $packs);
            $days[] = (int) $packs->first()->days;
        }

        $this->assertSame([5, 10, 15, 20, 25], $days, 'every unusable reward day count falls back to the product, never to 0');
    }

    public function test_a_reward_with_real_days_keeps_them(): void
    {
        $user = $this->makeUser();
        $ware = $this->rawWare(5);

        app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $ware, 12, null, 'qa-420', 0);

        $this->assertSame(12, (int) $this->packsOf($user->id, $ware->id)->first()->days);
    }

    public function test_a_reward_for_a_ware_with_no_duration_anywhere_grants_nothing(): void
    {
        $user = $this->makeUser();
        $ware = $this->rawWare(0);

        app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $ware, 0, null, 'qa-420', 0);

        $this->assertCount(0, $this->packsOf($user->id, $ware->id));
    }

    // ------------------------- 4. event rewards: UserCommon::addEvintsWareToUser

    public function test_an_event_reward_with_zero_days_gets_the_products_duration(): void
    {
        $user = $this->makeUser();
        $ware = $this->rawWare(6);

        app(\Modules\Mall\Support\Packs\PackGrant::class)->addEvintsWareToUser($user, $ware, 0, null, 'qa-420');

        $this->assertSame(6, (int) $this->packsOf($user->id, $ware->id)->first()->days);
    }

    public function test_an_event_reward_for_a_ware_with_no_duration_is_skipped_not_thrown(): void
    {
        // Round 2 (adversarial review): the distributors are not atomic, so a throw here
        // lost coins/markers/other prizes. The prize is skipped and logged instead.
        $user = $this->makeUser();
        $ware = $this->rawWare(0);

        app(\Modules\Mall\Support\Packs\PackGrant::class)->addEvintsWareToUser($user, $ware, 0, null, 'qa-420');

        $this->assertCount(0, $this->packsOf($user->id, $ware->id));
    }

    // ------------------------------- 6. the panel: "dedicate" a ware to a user

    public function test_the_panel_dedicate_with_blank_days_takes_the_products_duration(): void
    {
        $user = User::factory()->create(['is_logout' => 0]);
        $user->forceFill(['uid' => $user->id])->save();
        $admin = $this->panelAdmin();
        $ware = $this->rawWare(30);

        // #425: blank -> the product's own duration (a typed 1-3650 is the operator's choice;
        // 0 and anything out of range are refused - see SpecialIdVipAdminCpDurationsTest).
        $response = $this->press($admin, \Modules\Mall\Admin\Actions\WareDedicateAction::class, [
            'id' => $ware->id, 'days' => '', 'user_id' => $user->id,
        ]);
        $this->assertSame('success', $response->json('toastr.type'));

        $this->assertSame([30], $this->packsOf($user->id, $ware->id)->pluck('days')->map(fn ($d) => (int) $d)->all());
    }

    public function test_the_panel_dedicate_refuses_a_ware_with_no_duration(): void
    {
        $user = User::factory()->create(['is_logout' => 0]);
        $user->forceFill(['uid' => $user->id])->save();
        $admin = $this->panelAdmin();
        $ware = $this->rawWare(0);

        $response = $this->press($admin, \Modules\Mall\Admin\Actions\WareDedicateAction::class, [
            'id' => $ware->id, 'days' => '', 'user_id' => $user->id,
        ]);

        $this->assertSame('error', $response->json('toastr.type'));
        $this->assertCount(0, $this->packsOf($user->id, $ware->id));
    }

    // ---------------------------------------------------- 7. VIP level wares

    private function vipFixture(int $userVipDays): array
    {
        $ware = Ware::create([
            'get_type' => 4, 'type' => 4, 'name' => 'QA-420-VIP-FRAME-' . uniqid(), 'price' => 500,
            'enable' => 1, 'expire' => 30, 'show_img' => '1.png', 'level' => null,
        ]);
        $vip = OVip::create(['name' => 'QA-VIP-' . uniqid(), 'level' => random_int(100, 250), 'price' => 1000, 'expire' => 30, 'img' => 'qa/vip.png']);
        $ware->update(['level' => $vip->level, 'is_active_for_vip' => 1]);
        $priv = DB::table('vip_privileges')->insertGetId(['name' => 'QA-PRIV-' . uniqid(), 'type' => 4, 'created_at' => now(), 'updated_at' => now()]);
        $vip->privilegs()->attach($priv);

        $user = User::factory()->create();
        $userVip = UserVip::create([
            'type' => 0, 'sender_id' => 0, 'user_id' => $user->id, 'vip_id' => $vip->id,
            'expire' => null, 'days' => $userVipDays, 'qty' => 1, 'price' => $vip->price, 'total' => $vip->price,
            'is_used' => 0, 'using' => 0, 'num_used' => 0,
        ]);

        return [$user, $ware, $userVip];
    }

    public function test_a_vip_with_days_grants_its_ware_for_exactly_the_vip_time(): void
    {
        [$user, $ware, $userVip] = $this->vipFixture(30);

        VipCommon::handleVipActivation($userVip->fresh());

        $pack = $this->packsOf($user->id, $ware->id)->first();
        $this->assertNotNull($pack);
        $this->assertGreaterThan(time() + 29 * 86400, (int) $pack->expire);
        $this->assertLessThanOrEqual(time() + 31 * 86400, (int) $pack->expire);
    }

    public function test_a_vip_with_no_days_grants_no_ware_pack(): void
    {
        [$user, $ware, $userVip] = $this->vipFixture(0);

        VipCommon::handleVipActivation($userVip->fresh());

        $this->assertCount(0, $this->packsOf($user->id, $ware->id), 'a VIP with no time left has no time to give its items');
    }

    // -------------------------- 8. the last line: the Pack and Ware models

    public function test_a_pack_cannot_be_created_without_a_positive_duration(): void
    {
        $user = $this->makeUser();
        $ware = $this->rawWare(7);

        $shapes = [
            'days 0'              => ['days' => 0],
            'days null'           => ['days' => null],
            'nothing at all'      => [],
            'negative days'       => ['days' => -1],
            'expire 0'            => ['days' => 5, 'expire' => 0],
            'expire in the past'  => ['expire' => time() - 100],
            'expire negative'     => ['expire' => -5],
        ];

        foreach ($shapes as $label => $attrs) {
            try {
                Pack::create(array_merge(['user_id' => $user->id, 'type' => 4, 'get_type' => 4, 'target_id' => $ware->id, 'num' => 1], $attrs));
                $this->fail("a pack with [{$label}] was written");
            } catch (InvalidDurationException $e) {
                $this->assertTrue(true);
            }
        }

        $this->assertCount(0, $this->packsOf($user->id, $ware->id));
    }

    public function test_a_pack_with_a_real_duration_is_written(): void
    {
        $user = $this->makeUser();
        $ware = $this->rawWare(7);

        Pack::create(['user_id' => $user->id, 'type' => 4, 'get_type' => 4, 'target_id' => $ware->id, 'num' => 1, 'days' => 3]);
        Pack::create(['user_id' => $user->id, 'type' => 4, 'get_type' => 1, 'target_id' => $ware->id, 'num' => 1, 'expire' => time() + 86400]);

        $this->assertCount(2, $this->packsOf($user->id, $ware->id));
    }

    public function test_a_running_pack_cannot_be_edited_into_a_permanent_one(): void
    {
        $user = $this->makeUser();
        $ware = $this->rawWare(7);
        $pack = Pack::create(['user_id' => $user->id, 'type' => 4, 'get_type' => 4, 'target_id' => $ware->id, 'num' => 1, 'expire' => time() + 86400]);

        $this->expectException(InvalidDurationException::class);

        $pack->update(['expire' => 0]);
    }

    public function test_a_legacy_permanent_pack_can_still_be_used_and_saved(): void
    {
        $user = $this->makeUser();
        $ware = $this->rawWare(7);
        $legacyId = (int) DB::table('packs')->insertGetId([
            'user_id' => $user->id, 'type' => 4, 'get_type' => 4, 'target_id' => $ware->id, 'num' => 1,
            'days' => 0, 'expire' => null, 'is_used' => 0, 'using' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        // The first use of a legacy pack stamps expire = 0 (PackService::usedPack): that
        // must keep working - only NEW permanence is refused.
        $pack = Pack::findOrFail($legacyId);
        $pack->update(['is_used' => 1, 'using' => 1, 'expire' => 0]);

        $this->assertSame(0, (int) DB::table('packs')->where('id', $legacyId)->value('expire'));
    }

    public function test_a_ware_cannot_be_saved_without_a_duration(): void
    {
        foreach ([0, null, -1] as $broken) {
            try {
                Ware::create(['get_type' => 4, 'type' => 4, 'name' => 'QA-420-BAD', 'price' => 10, 'enable' => 1, 'expire' => $broken]);
                $this->fail('a store product with expire=' . json_encode($broken) . ' was saved');
            } catch (InvalidDurationException $e) {
                $this->assertTrue(true);
            }
        }

        $this->assertSame(0, DB::table('wares')->where('name', 'QA-420-BAD')->count());
    }

    public function test_a_ware_with_a_duration_saves_and_a_running_product_cannot_lose_it(): void
    {
        $ware = Ware::create(['get_type' => 4, 'type' => 4, 'name' => 'QA-420-OK', 'price' => 10, 'enable' => 1, 'expire' => 14]);
        $this->assertSame(14, (int) $ware->fresh()->expire);

        $this->expectException(InvalidDurationException::class);
        $ware->update(['expire' => 0]);
    }

    public function test_a_legacy_permanent_ware_can_still_be_switched_off_or_repriced(): void
    {
        $ware = $this->rawWare(0);

        $ware->update(['enable' => 0, 'price' => 55]);

        $this->assertSame(55, (int) DB::table('wares')->where('id', $ware->id)->value('price'));
    }

    public function test_only_vip_owned_wares_may_have_no_duration_special_ids_and_cp_cards_need_one_too(): void
    {
        // get_type 1: the VIP decides how long. #425 (owner, 2026-10-01): the special ID (25)
        // and the CP couple card (100) are no longer exempt - a duration like any product.
        Ware::create(['get_type' => 1, 'type' => 4, 'name' => 'QA-420-VIPW', 'enable' => 1, 'expire' => 0, 'level' => 3]);

        foreach ([['type' => 25, 'value' => 'qa420'], ['type' => 100, 'value' => null]] as $x) {
            try {
                Ware::create(['get_type' => 4, 'name' => 'QA-420-NOEXP', 'enable' => 1, 'expire' => 0] + $x);
                $this->fail('type ' . $x['type'] . ' with expire 0 was saved');
            } catch (InvalidDurationException $e) {
                $this->assertTrue(true);
            }
        }

        $this->assertSame(1, DB::table('wares')->whereIn('name', ['QA-420-VIPW', 'QA-420-NOEXP'])->count());
    }

    // ------------------------------------------- 9. the panel: editing a pack

    public function test_the_panel_cannot_subtract_a_pack_down_to_forever(): void
    {
        $user = $this->makeUser();
        $ware = $this->rawWare(7);
        $pack = Pack::create(['user_id' => $user->id, 'type' => 4, 'get_type' => 4, 'target_id' => $ware->id, 'num' => 1, 'expire' => time() + 5 * 86400]);

        // Lower by far more than is left: used to land on a negative/zero expire.
        try {
            \Modules\Mall\Support\PackDuration::adjust($pack->fresh(), 400, false);
            $this->fail('lowering past the end must be refused');
        } catch (InvalidDurationException $e) {
            $this->assertGreaterThan(time(), (int) DB::table('packs')->where('id', $pack->id)->value('expire'));
        }
    }

    public function test_the_panel_adjusts_an_unstarted_pack_through_its_days(): void
    {
        $user = $this->makeUser();
        $ware = $this->rawWare(7);
        $pack = Pack::create(['user_id' => $user->id, 'type' => 4, 'get_type' => 4, 'target_id' => $ware->id, 'num' => 1, 'days' => 7]);

        \Modules\Mall\Support\PackDuration::adjust($pack->fresh(), 3, true);
        $this->assertSame(10, (int) DB::table('packs')->where('id', $pack->id)->value('days'));

        \Modules\Mall\Support\PackDuration::adjust($pack->fresh(), 4, false);
        $this->assertSame(6, (int) DB::table('packs')->where('id', $pack->id)->value('days'));

        $this->expectException(InvalidDurationException::class);
        \Modules\Mall\Support\PackDuration::adjust($pack->fresh(), 6, false); // would leave 0 days = forever
    }

    public function test_the_pack_free_route_cannot_lower_a_pack_to_zero_which_reads_as_forever(): void
    {
        $user = $this->makeUser();
        $ware = $this->rawWare(7);
        $admin = $this->panelAdmin();
        $running = (int) DB::table('packs')->insertGetId([
            'user_id' => $user->id, 'type' => 4, 'get_type' => 4, 'target_id' => $ware->id, 'num' => 1,
            'days' => 3, 'expire' => 3 * 86400, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $unstarted = (int) DB::table('packs')->insertGetId([
            'user_id' => $user->id, 'type' => 4, 'get_type' => 4, 'target_id' => $ware->id, 'num' => 1,
            'days' => 7, 'expire' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'admin')->post('/admin/pack/free', ['id' => $running, 'type' => 1, 'days' => 3]);
        $this->actingAs($admin, 'admin')->post('/admin/pack/free', ['id' => $unstarted, 'type' => 1, 'days' => 7]);

        $this->assertSame(3 * 86400, (int) DB::table('packs')->where('id', $running)->value('expire'), 'lowering to 0 must be refused, not saved as permanent');
        $this->assertSame(7, (int) DB::table('packs')->where('id', $unstarted)->value('days'), 'removing every day of an unstarted pack must be refused');
    }

    public function test_the_pack_free_route_lowers_an_unstarted_pack_instead_of_raising_it(): void
    {
        $user = $this->makeUser();
        $ware = $this->rawWare(7);
        $admin = $this->panelAdmin();
        $unstarted = (int) DB::table('packs')->insertGetId([
            'user_id' => $user->id, 'type' => 4, 'get_type' => 4, 'target_id' => $ware->id, 'num' => 1,
            'days' => 7, 'expire' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'admin')->post('/admin/pack/free', ['id' => $unstarted, 'type' => 1, 'days' => 2]);

        $this->assertSame(5, (int) DB::table('packs')->where('id', $unstarted)->value('days'), '"lower" used to add the days when the pack had not started');
    }

    // ----------------------------------- 11. the panel: saving a product form

    /** @return array<string, array{0: string, 1: array}> screen => [url, extra fields] */
    private function productForms(): array
    {
        return [
            'wares (store items)'         => ['/admin/wares', ['get_type' => 4]],
            'wares_dedicate'              => ['/admin/wares_dedicate', ['get_type' => 4, 'image_type' => 'png']],
        ];
    }

    /** WareController refuses a new product with no picture at all (#714), so give it one. */
    private function imageFor(string $screen): array
    {
        return str_starts_with($screen, 'wares (') || $screen === 'wares_dedicate'
            ? ['show_img' => UploadedFile::fake()->image('qa420.png', 20, 20)]
            : [];
    }

    public function test_no_product_form_saves_a_product_without_a_duration(): void
    {
        $admin = $this->panelAdmin();

        foreach ($this->productForms() as $screen => [$url, $extra]) {
            foreach (['', '0', '-3', 'abc'] as $broken) {
                $name = 'QA-420-FORM-' . uniqid();
                $this->app['auth']->forgetGuards();
                $this->actingAs($admin, 'admin')->post($url, array_merge([
                    'type' => 4, 'name' => $name, 'price' => 10, 'expire' => $broken,
                ], $extra, $this->imageFor($screen)));

                $this->assertSame(
                    0,
                    DB::table('wares')->where('name', $name)->count(),
                    "{$screen}: a product posted with expire=" . json_encode($broken) . ' was saved'
                );
            }
        }
    }

    public function test_the_product_forms_still_save_a_product_with_a_duration(): void
    {
        $admin = $this->panelAdmin();

        foreach ($this->productForms() as $screen => [$url, $extra]) {
            $name = 'QA-420-FORM-OK-' . uniqid();
            $this->app['auth']->forgetGuards();
            $this->actingAs($admin, 'admin')->post($url, array_merge([
                'type' => 4, 'name' => $name, 'price' => 10, 'expire' => '14',
            ], $extra, $this->imageFor($screen)));

            $row = DB::table('wares')->where('name', $name)->first();
            $this->assertNotNull($row, "{$screen}: a product with a duration must save");
            $this->assertSame(14, (int) $row->expire, "{$screen}: the duration must be stored as typed");
        }
    }

    // ------------------------------------------------ 10. what the panel prints

    public function test_the_package_tab_tells_an_unstarted_pack_from_a_permanent_one(): void
    {
        $unstarted = new Pack(['days' => 7]);
        $unstarted->expire = null;
        $this->assertStringNotContainsString('∞', $unstarted->durationLabel(), 'an unstarted 7-day pack is not forever');
        $this->assertStringContainsString('7', $unstarted->durationLabel());

        $running = new Pack(['days' => 7, 'expire' => 1893456000]);
        $this->assertSame(date('Y-m-d H:i:s', 1893456000), $running->durationLabel());

        $legacyPermanent = new Pack(['days' => 0, 'expire' => 0]);
        $this->assertSame(__('Forever'), $legacyPermanent->durationLabel(), '#732: an old open-ended row says so, in words, never with the sign');

        $legacyUnstartedNoDays = new Pack(['days' => 0]);
        $legacyUnstartedNoDays->expire = null;
        $this->assertSame(__('Forever'), $legacyUnstartedNoDays->durationLabel());
    }
}
