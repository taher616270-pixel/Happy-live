<?php

namespace Modules\Mall\Tests\Feature;

use App\Facades\CustomNotification;
use App\Models\AppFeature;
use Modules\Mall\Models\Pack;
use Modules\Mall\Models\Ware;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Modules\Mall\Services\StoreKindHooks;
use Modules\Mall\Services\StoreTypes;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The frames (4 and 28), the bubble (5), the entrance (6) and the wabble (12) are the store's own kinds, sold whenever the store is open; a
 * feature that sells its own kind (the special id, 25) offers it through StoreTypes::offer and sells it only while that feature is installed
 * and its app switch is open. What the owner arranged in the Store Types screen is kept for a kind whose feature is away, what users own
 * stays in their bag, and a feature's own rules reach the store through StoreKindHooks, never by name.
 */
class StoreKindsAddonTest extends RegressionTestCase
{
    private const ADDONS = [25 => 'special_id'];

    protected function setUp(): void
    {
        parent::setUp();

        StoreTypes::offer(25, 'special_id', 60);
        Queue::fake();
        Http::fake();
        CustomNotification::spy();
        DB::table('app_features')->updateOrInsert(['slug' => 'mall'], ['status' => 1]);
        foreach (self::ADDONS as $slug) {
            DB::table('app_features')->updateOrInsert(['slug' => $slug], ['name' => $slug, 'status' => 1]);
            Cache::forget("app_feature_status_{$slug}");
        }
        Cache::forget('app_feature_status_mall');
        \App\Support\FeatureSwitch::flush();
    }

    protected function tearDown(): void
    {
        foreach (self::ADDONS as $slug) {
            Cache::forget("app_feature_status_{$slug}");
        }
        parent::tearDown();
    }

    private function close(string $slug): void
    {
        AppFeature::query()->where('slug', $slug)->first()->update(['status' => 0]);
    }

    private function ware(int $type, array $extra = []): Ware
    {
        return Ware::query()->create($extra + [
            'name' => 'QA-kind-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type, 'get_type' => 4,
            'price' => 100, 'expire' => 7, 'num' => 1,
        ]);
    }

    public function test_every_kind_is_offered_the_own_ones_always_and_a_features_while_it_is_open(): void
    {
        foreach ([4, 5, 6, 12, 28, 25] as $type) {
            $this->assertTrue(StoreTypes::isOffered($type), "type {$type}");
        }
        $this->assertSame([4, 5, 6, 12, 25, 28], StoreTypes::enabledTypes());
        $this->assertSame(array_fill(0, 6, true), array_column(StoreTypes::all(), 'installed'));
    }

    public function test_the_profile_frame_is_the_stores_own_and_a_frame(): void
    {
        $this->assertSame(['4', '5', '6', '12', '28'], array_map('strval', array_keys(StoreTypes::OWN_KINDS)));
        foreach ([28] as $type) {
            $this->assertTrue(StoreTypes::isOffered($type));
        }
        $this->assertFalse(StoreTypes::isOffered(999), 'a kind outside the store is not offered');
    }

    public function test_a_closed_addon_switch_takes_its_kind_off_sale_and_the_tab_comes_out_closed(): void
    {
        $this->close('special_id');

        $this->assertFalse(StoreTypes::isOffered(25));
        $this->assertTrue(StoreTypes::isStopped(25));
        $this->assertNotContains(25, StoreTypes::enabledTypes());
        $this->assertContains(4, StoreTypes::enabledTypes(), 'the other kinds are not touched');
        $row = collect(StoreTypes::forApp())->firstWhere('type', 25);
        $this->assertSame(['type' => 25, 'order' => 5, 'enabled' => false], $row);
        $this->assertFalse(collect(StoreTypes::all())->firstWhere('type', 25)['installed']);
    }

    public function test_a_kind_off_sale_is_not_listed_and_not_sold_not_even_as_a_gift_and_costs_nothing(): void
    {
        StoreTypes::save([4, 5, 12, 25, 28, 6], [4, 5, 12, 25, 28]);
        $buyer = $this->makeUser(['coin_balance' => 100000]);
        $friend = $this->makeUser(['coin_balance' => 0]);
        $ware = $this->ware(6);
        $open = $this->ware(4);
        Sanctum::actingAs($buyer);
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class]);

        $this->assertSame([], $this->getJson('/api/mall/wares?type=6')->assertOk()->json('data'), 'not listed');
        $this->postJson('/api/mall/buy', ['ware_id' => $ware->id, 'qty' => 1])->assertStatus(422);
        $this->postJson('/api/mall/send', ['ware_id' => $ware->id, 'to_id' => $friend->id, 'qty' => 1])->assertStatus(422);
        $this->assertSame(100000, (int) DB::table('users')->where('id', $buyer->id)->value('coin_balance'));
        $this->assertSame(0, Pack::query()->where('target_id', $ware->id)->count());
        $this->assertContains($open->id, array_column($this->getJson('/api/mall/wares?type=4')->assertOk()->json('data'), 'id'), 'an open kind is listed as ever');
    }

    public function test_what_a_user_owns_of_a_kind_off_sale_stays_in_the_bag(): void
    {
        StoreTypes::save([5, 6, 12, 7, 25, 28, 4], [5, 6, 12, 25, 28]);
        $user = $this->makeUser();
        $ware = $this->ware(4);
        $pack = Pack::query()->create([
            'user_id' => $user->id, 'type' => 4, 'get_type' => 4, 'target_id' => $ware->id, 'num' => 1, 'is_read' => 1, 'use_num' => 1,
            'days' => 7, 'price' => 100, 'receive_type' => 'buy-ware',
        ]);

        $this->assertTrue(StoreTypes::isStopped(4));
        $this->assertNotNull(Pack::query()->find($pack->id));
    }

    public function test_the_owners_arrangement_is_kept_for_a_kind_whose_addon_is_away_and_comes_back_with_it(): void
    {
        StoreTypes::save([25, 4, 5, 6, 12, 28], [25, 4, 5, 6, 12, 28]);
        $this->close('special_id');

        // the owner saves the screen again while the feature is away: its row has no switch there, so what was chosen stays
        StoreTypes::save([25, 4, 5, 6, 12, 28], [4, 5, 6, 12, 28]);
        $this->assertSame([25, 4, 5, 6, 12, 28], array_column(StoreTypes::all(), 'type'));

        AppFeature::query()->where('slug', 'special_id')->first()->update(['status' => 1]);
        $this->assertTrue(StoreTypes::isOffered(25));
        $this->assertContains(25, StoreTypes::enabledTypes(), 'back with the feature, as the owner left it (open)');
    }

    public function test_the_owner_can_still_close_a_kind_whose_addon_is_there(): void
    {
        StoreTypes::save([4, 5, 6, 12, 25, 28], [4, 6, 12, 25, 28]);

        $this->assertTrue(StoreTypes::isStopped(5));
        $this->assertTrue(StoreTypes::isOffered(5), 'offered by its add-on, closed by the owner: two different switches');
    }

    public function test_the_products_screen_offers_only_the_kinds_on_sale(): void
    {
        $this->close('special_id');
        $names = \Modules\Mall\Admin\Controllers\WareController::formTypeNames();

        $this->assertArrayNotHasKey(25, $names);
        $this->assertArrayHasKey(4, $names);
        $this->assertArrayNotHasKey(25, \Modules\Mall\Admin\Controllers\WareController::tabTypes());
    }

    public function test_a_kind_with_no_hooks_behaves_as_a_plain_kind(): void
    {
        $this->assertFalse(StoreKindHooks::has(4, 'listing'));
        $this->assertNull(StoreKindHooks::get(4, 'maxQuantity'));
        $rows = collect([1, 2]);
        $this->assertSame($rows, StoreKindHooks::apply(4, 'decorate', $rows), 'no hook: the value goes through untouched');
        $this->assertNull(StoreKindHooks::get('abc', 'listing'), 'a non-numeric kind has no hooks');
    }

    public function test_the_special_id_addon_registers_its_rules_in_the_hooks(): void
    {
        if (! StoreKindHooks::has(25, 'listing')) {
            $this->markTestSkipped('the special id feature is not installed here');
        }
        $this->assertSame([1, 'a special id is bought one at a time'], StoreKindHooks::get(25, 'maxQuantity'));
        foreach (['listing', 'decorate', 'taken', 'gridColumns', 'formFields', 'normalize'] as $name) {
            $this->assertTrue(StoreKindHooks::has(25, $name), $name);
        }
        $this->assertFalse(StoreKindHooks::has(5, 'maxQuantity'));
    }

    public function test_the_store_names_no_addon_class_and_no_pack(): void
    {
        $files = array_merge(
            glob(base_path('Modules/Mall/Services/{MallService,StoreTypes,StoreKindHooks,WareLevelGate}.php'), GLOB_BRACE) ?: [],
            glob(base_path('Modules/Mall/Http/Controllers/Api/MallController.php')) ?: [],
            glob(base_path('Modules/Mall/Admin/Controllers/*.php')) ?: [],
            glob(base_path('Modules/Mall/Admin/Actions/WareDedicateAction.php')) ?: [],
        );
        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $source = (string) file_get_contents($file);
            $this->assertDoesNotMatchRegularExpression('/Modules\\\\(SpecialId|MallFrames|MallBubble|MallEntrance|MallWabble)\\\\/', $source, basename($file) . ' names an add-on class: the add-on registers through StoreKindHooks');
        }
        foreach (['MallService.php', 'StoreTypes.php', 'StoreKindHooks.php', 'WareLevelGate.php'] as $name) {
            $source = '';
            foreach (token_get_all((string) file_get_contents(base_path('Modules/Mall/Services/' . $name))) as $token) {
                if (! is_array($token) || ! in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    $source .= is_array($token) ? $token[1] : $token;
                }
            }
            $this->assertDoesNotMatchRegularExpression('/\bPack\b|PackRepository|packs\b/', $source, "{$name} touches a pack: the store hands it to the bag (BagDelivery)");
        }
    }
}
