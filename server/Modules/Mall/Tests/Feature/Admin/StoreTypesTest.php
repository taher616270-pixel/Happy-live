<?php

namespace Modules\Mall\Tests\Feature\Admin;

use App\Facades\CustomNotification;
use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\Admin;
use App\Models\User;
use Modules\Mall\Services\StoreTypes;
use Database\Seeders\AdminMenuRebuildSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#715: the order of the store's tabs and which kinds are open. One settings row (`mall_types`) is
 * written by the "Store Types" screen, served to the app by app-check, and enforced by the mall endpoints (a stopped kind is not
 * listed and not sold, neither to oneself nor as a gift; what users own stays).
 */
class StoreTypesTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;
    use \Modules\Mall\Tests\Support\RequiresFeatures;
    use \Modules\Mall\Tests\Support\OpensTheWallet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Mall');

        Queue::fake();
        Http::fake(['*' => Http::response([], 200)]);
        CustomNotification::spy();
        DB::table('app_features')->updateOrInsert(['slug' => 'mall'], ['status' => 1]);
        \App\Support\FeatureSwitch::flush();
        settings()->set(StoreTypes::KEY, '[]');
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
    }

    /** the store alone: the kinds it sells itself, in the order given (a kind an add-on offers joins the list only when that add-on is installed, and is not judged here) */
    private function own(array $types): array
    {
        return array_values(array_filter($types, fn ($type) => isset(StoreTypes::OWN_KINDS[(int) $type])));
    }

    private function admin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'st715-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'st715',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::find($id);
    }

    private function ware(int $type, array $extra = []): int
    {
        return (int) DB::table('wares')->insertGetId($extra + [
            'name' => 'QA-715-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type, 'get_type' => 4,
            'price' => 100, 'expire' => 7, 'num' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_nothing_stored_sells_the_six_kinds_in_the_owners_order(): void
    {
        // the kinds an add-on offers (the special id) join the list when that add-on is installed: the store's own are judged here
        $own = fn (array $types) => array_values(array_intersect($types, array_keys(StoreTypes::OWN_KINDS)));
        $this->assertSame([4, 5, 6, 12, 28], $own(array_column(StoreTypes::all(), 'type')));
        $this->assertSame([4, 5, 6, 12, 28], $own(StoreTypes::enabledTypes()));
        $this->assertSame(range(1, count(StoreTypes::all())), array_column(StoreTypes::all(), 'order'));
        $this->assertFalse(StoreTypes::isStopped(4));
    }

    public function test_the_order_and_the_switches_are_kept_and_junk_is_ignored(): void
    {
        StoreTypes::save([28, 4, 999, 4, 'abc', 5], [4, 28, 999]);

        $all = StoreTypes::all();
        $this->assertSame([28, 4, 5, 6, 12], $this->own(array_column($all, 'type')), 'unknown and repeated types are dropped, missing ones follow in the default order');
        $this->assertSame(
            [28 => true, 4 => true, 5 => false, 6 => false, 12 => false],
            array_column(array_filter($all, fn ($row) => isset(StoreTypes::OWN_KINDS[$row['type']])), 'enabled', 'type')
        );
        $this->assertTrue(StoreTypes::isStopped(5));
        $this->assertFalse(StoreTypes::isStopped(4));
        $this->assertFalse(StoreTypes::isStopped(100), 'a kind outside the store is not this switch\'s to refuse');
    }

    public function test_a_corrupt_stored_value_falls_back_to_selling_everything(): void
    {
        settings()->set(StoreTypes::KEY, '{not json');
        $this->assertSame([4, 5, 6, 12, 28], array_values(array_intersect(StoreTypes::enabledTypes(), array_keys(StoreTypes::OWN_KINDS))));
    }

    public function test_the_screen_lists_the_kinds_in_order_and_saves_a_new_order_and_switch(): void
    {
        app()->setLocale('ar');
        $this->withSession(['locale' => 'ar']);
        $admin = $this->admin();

        $html = $this->actingAs($admin, 'admin')->get('/admin/store-types')->assertOk()->getContent();
        preg_match_all('#<tr data-type="(\d+)">#', $html, $m);
        $this->assertSame(['4', '5', '6', '12', '28'], $this->own($m[1]));
        $this->assertStringContainsString('إطار الصورة الشخصية', $html);

        $this->actingAs($admin, 'admin')->post('/admin/store-types/save', [
            'order' => [5, 4, 6, 12, 28],
            'enabled' => [4, 6, 12, 28],
        ])->assertRedirect();

        $this->assertSame([5, 4, 6, 12, 28], $this->own(array_column(StoreTypes::all(), 'type')));
        $this->assertTrue(StoreTypes::isStopped(5));
        $this->assertSame(
            ['type' => 5, 'order' => 1, 'enabled' => false],
            StoreTypes::forApp()[0]
        );
    }

    public function test_app_check_serves_mall_types(): void
    {
        StoreTypes::save([4, 28, 5, 6, 12], [4, 28, 6, 12]);

        $json = $this->postJson('/api/config/app-check', ['version' => '40', 'version_name' => '1.0.40', 'OS' => 'Android'])->assertOk()->json();
        $types = $json['data']['mall_types'] ?? $json['mall_types'] ?? null;

        $this->assertNotNull($types, 'app-check has no mall_types');
        $this->assertSame([4, 28, 5, 6, 12], $this->own(array_column($types, 'type')));
        $this->assertSame([true, true, false], array_slice(array_column($types, 'enabled'), 0, 3));
        $this->assertSame([1, 2, 3], array_slice(array_column($types, 'order'), 0, 3));
    }

    public function test_a_stopped_kind_is_not_listed_and_is_refused_on_buy_and_gift_with_nothing_charged(): void
    {
        $this->openTheWallet(); // the sale runs through the wallet: with its switch closed every sale is refused, and the refusals below would prove nothing
        $buyer = User::factory()->create(['coin_balance' => 5000]);
        $friend = User::factory()->create();
        $stopped = $this->ware(5);
        $open = $this->ware(4);
        StoreTypes::save([4, 5, 6, 12, 28], [4, 6, 12, 28]);
        Sanctum::actingAs($buyer);

        $this->assertCount(0, $this->getJson('/api/mall/wares?type=5')->assertOk()->json('data'));
        $this->assertContains($open, array_column($this->getJson('/api/mall/wares?type=4')->assertOk()->json('data'), 'id'));

        $this->postJson('/api/mall/buy', ['ware_id' => $stopped])->assertStatus(422);
        $this->postJson('/api/mall/send', ['ware_id' => $stopped, 'to_id' => $friend->id])->assertStatus(422);

        $this->assertSame(5000, (int) DB::table('users')->where('id', $buyer->id)->value('coin_balance'), 'a refused sale must not charge');
        $this->assertSame(0, DB::table('packs')->where('target_id', $stopped)->count());

        $this->postJson('/api/mall/buy', ['ware_id' => $open])->assertOk();
        $this->assertSame(4900, (int) DB::table('users')->where('id', $buyer->id)->value('coin_balance'), 'control: an open kind still sells');
    }

    public function test_what_a_user_already_owns_of_a_stopped_kind_stays(): void
    {
        $user = User::factory()->create();
        $ware = $this->ware(5);
        $pack = DB::table('packs')->insertGetId([
            'user_id' => $user->id, 'type' => 5, 'get_type' => 4, 'target_id' => $ware, 'num' => 1, 'days' => 7,
            'is_used' => 0, 'using' => 0, 'use_num' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        StoreTypes::save([4, 5, 6, 12, 28], [4, 6, 12, 28]);

        $this->assertTrue(DB::table('packs')->where('id', $pack)->exists());
    }

    public function test_the_menu_has_one_store_types_row_gated_by_the_products_permission(): void
    {
        // the Store menu is the store feature's own (feature.json), not the base seeder's
        $manifest = json_decode((string) file_get_contents(base_path('Modules/Mall/feature.json')), true);
        $leaf = collect($manifest['slots']['panel_menu'])->firstWhere('title', 'Store')['children'];
        $this->assertSame('browse-store', collect($leaf)->firstWhere('uri', 'store-types')['permission']);
        $this->assertNull(collect(AdminMenuRebuildSeeder::tree())->firstWhere('title', 'Store'), 'the base seeder no longer plants the Store section');

        $storeId = \Modules\Mall\Tests\Support\StoreMenu::ensureSection();
        DB::table('admin_menu')->where('uri', 'store-types')->delete();

        $migration = require base_path('Modules/Mall/Database/Migrations/2026_10_08_130000_add_store_types_admin_menu.php');
        $migration->up();
        $migration->up();

        $rows = DB::table('admin_menu')->where('uri', 'store-types')->get();
        $this->assertCount(1, $rows);
        $this->assertSame($storeId, (int) $rows[0]->parent_id);
        $this->assertSame('browse-store', $rows[0]->permission);
    }

    public function test_the_screen_names_exist_in_every_language(): void
    {
        foreach (glob(base_path('Modules/Mall/Resources/lang/*.json')) as $file) {
            $json = json_decode(file_get_contents($file), true);
            foreach (['Store Types', 'store_types_help', 'store_types_up', 'store_types_down'] as $key) {
                $this->assertNotEmpty($json[$key] ?? null, basename($file) . " has no '{$key}'");
                if (basename($file) !== 'en.json') {
                    $this->assertNotSame($key, $json[$key]);
                }
            }
        }
    }

    public function test_the_wabble_list_does_not_list_a_stopped_kind(): void
    {
        $user = User::factory()->create();
        $wabble = $this->ware(12);
        Sanctum::actingAs($user);

        $this->assertContains($wabble, array_column($this->getJson('/api/mall/wabbleAll')->assertOk()->json('data'), 'id'));

        StoreTypes::save([4, 5, 6, 12, 28], [4, 6, 28]);

        $this->assertNotContains($wabble, array_column($this->getJson('/api/mall/wabbleAll')->assertOk()->json('data'), 'id'));
    }

    public function test_the_bag_still_lists_what_the_user_owns_of_a_stopped_kind(): void
    {
        $user = User::factory()->create();
        $ware = $this->ware(5);
        DB::table('packs')->insert([
            'user_id' => $user->id, 'type' => 5, 'get_type' => 4, 'target_id' => $ware, 'num' => 1, 'days' => 7,
            'is_used' => 0, 'using' => 0, 'use_num' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        StoreTypes::save([4, 5, 6, 12, 28], [4, 6, 12, 28]);
        Sanctum::actingAs($user);

        $rows = $this->getJson('/api/user_info/my_pack?type=5')->assertOk()->json('data');
        $this->assertNotEmpty($rows, 'the bag must keep what the user owns of a stopped kind (#715)');
    }

    public function test_the_product_forms_offer_the_six_kinds_and_only_the_purchase_way(): void
    {
        $admin = $this->admin();

        $form = $this->actingAs($admin, 'admin')->get('/admin/wares/create')->assertOk()->getContent();
        preg_match('#<select[^>]*id="type"[^>]*>(.*?)</select>#s', $form, $m);
        preg_match_all('#<option value="(\d+)"#', $m[1] ?? '', $opts);
        // the special id is sold by its own feature and is no ware kind of the store, so the form never draws it
        $wareKinds = array_values(array_filter(StoreTypes::offeredTypes(), fn (int $type) => \Modules\Mall\Enums\WareType::tryFrom($type) !== null));
        $this->assertEqualsCanonicalizing($wareKinds, array_map('intval', $opts[1]), 'the product form must offer the six store kinds');

        // #737: a list with one option is not offered; a new product just takes purchase (4)
        $this->assertDoesNotMatchRegularExpression('#<select[^>]*name="get_type"#', $form);
        $this->assertMatchesRegularExpression('#<input[^>]*name="get_type"[^>]*value="4"#', $form, 'limited time purchase (6) is gone, only purchase is taken');
    }

    public function test_editing_a_product_of_an_old_kind_keeps_its_kind_in_the_list(): void
    {
        $admin = $this->admin();
        $ware = $this->ware(3);

        $form = $this->actingAs($admin, 'admin')->get("/admin/wares/{$ware}/edit")->assertOk()->getContent();
        preg_match('#<select[^>]*id="type"[^>]*>(.*?)</select>#s', $form, $m);
        preg_match_all('#<option value="(\d+)"#', $m[1] ?? '', $opts);
        $this->assertContains(3, array_map('intval', $opts[1]));
    }
}
