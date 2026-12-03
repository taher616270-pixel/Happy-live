<?php

namespace Modules\Mall\Tests\Feature\Admin;

use App\Facades\CustomNotification;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\Mall\Admin\Controllers\WareController;
use Modules\Mall\Services\StoreTypes;
use Modules\Mall\Tests\Support\RequiresFeatures;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * /admin/wares answered 500 ("Undefined array key 25") on a server that sells the special ID in the store: the product tabs read the name of
 * every kind the store knows out of the enum of the store's own types, which has no 25. A kind an add-on sells names itself when it offers
 * itself (StoreTypes::offer, 4th argument); a kind with no name shows its number. Neither may break the products screen, its tabs, its
 * filter or its Type column, and a product of the kind opens.
 */
class ProductsScreenKnowsEveryKindTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;
    use RequiresFeatures;

    /** @var array<int, array<string, mixed>> the kinds the add-ons offered at boot */
    private array $kindsAtBoot = [];

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Http::fake(['*' => Http::response([], 200)]);
        CustomNotification::spy();
        $this->kindsAtBoot = (new \ReflectionProperty(StoreTypes::class, 'kinds'))->getValue();
        DB::table('app_features')->updateOrInsert(['slug' => 'mall'], ['name' => 'mall', 'status' => 1]);
        \App\Support\FeatureSwitch::flush();
        \App\Services\AppFeatureService::forgetStatus('mall');
    }

    protected function tearDown(): void
    {
        (new \ReflectionProperty(StoreTypes::class, 'kinds'))->setValue(null, $this->kindsAtBoot);
        \App\Services\AppFeatureService::forgetStatus('mall');
        parent::tearDown();
    }

    protected function admin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'pk-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'pk',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::find($id);
    }

    private function ware(int $type, string $name): int
    {
        return (int) DB::table('wares')->insertGetId([
            'name' => $name, 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type, 'get_type' => 4,
            'price' => 100, 'expire' => 7, 'num' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return array<string, string> the visible name of each tab => its address */
    private function tabsOf(string $html): array
    {
        $doc = new \DOMDocument();
        @$doc->loadHTML('<?xml encoding="utf-8"?>' . $html);
        $tabs = [];
        foreach ((new \DOMXPath($doc))->query('//div[contains(@class,"pnl-tabs--pill")]/a') as $a) {
            $tabs[trim($a->textContent)] = $a->getAttribute('href');
        }

        return $tabs;
    }

    public function test_a_kind_with_no_name_of_its_own_shows_its_number_and_the_screen_opens(): void
    {
        StoreTypes::offer(77, 'mall', 61);
        $name = 'QA-kind-77-' . uniqid();
        $this->ware(77, $name);
        $admin = $this->admin();

        $html = $this->actingAs($admin, 'admin')->get('/admin/wares')->assertOk()->getContent();
        $tabs = $this->tabsOf($html);
        $this->assertArrayHasKey('77', $tabs, 'the kind has its tab, named by its number');
        $this->assertStringContainsString('type=77', $tabs['77']);

        $only = $this->actingAs($admin, 'admin')->get('/admin/wares?type=77')->assertOk()->getContent();
        $this->assertStringContainsString($name, $only, 'the tab lists the products of the kind');
    }

    public function test_a_kind_names_itself_when_it_offers_itself(): void
    {
        StoreTypes::offer(78, 'mall', 62, 'ware_type_13');
        $this->ware(78, 'QA-kind-78-' . uniqid());

        $html = $this->actingAs($this->admin(), 'admin')->get('/admin/wares')->assertOk()->getContent();

        $this->assertArrayHasKey(__('ware_type_13'), $this->tabsOf($html));
        $this->assertSame(__('ware_type_13'), StoreTypes::names()[78]);
        $this->assertSame(__('ware_type_13'), StoreTypes::label(78));
        $this->assertSame(__('ware_type_13'), WareController::typeNames()[78], 'the Type column names it');
    }

    public function test_the_store_types_screen_names_each_kind_the_same_way(): void
    {
        StoreTypes::offer(78, 'mall', 62, 'ware_type_13');
        StoreTypes::offer(77, 'mall', 61);

        $html = $this->actingAs($this->admin(), 'admin')->get('/admin/store-types')->assertOk()->getContent();

        $nameOf = function (int $type) use ($html): ?string {
            return preg_match('#<tr data-type="' . $type . '">.*?<td data-label="Type">\s*(.*?)\s*<input#s', $html, $m) ? $m[1] : null;
        };
        $this->assertSame(\Modules\Mall\Enums\WareType::Entrance->label(), $nameOf(6), 'a kind of the enum');
        $this->assertSame(__('ware_type_13'), $nameOf(78), 'a kind that gave its name');
        $this->assertSame('77', $nameOf(77), 'a kind with no name shows its number');
    }

    public function test_every_kind_the_enum_knows_keeps_its_name_and_its_place(): void
    {
        StoreTypes::offer(78, 'mall', 62, 'ware_type_13');

        $names = StoreTypes::names();

        $this->assertSame(\Modules\Mall\Enums\WareType::Entrance->label(), $names[6]);
        $this->assertSame(\Modules\Mall\Enums\WareType::AvatarFrame->label(), $names[4]);
        $this->assertSame([4, 5, 6, 12, 28, 78], array_values(array_diff(array_keys($names), [25])), 'the enum kinds in its order, then the add-on kind');
    }

    public function test_with_the_special_id_installed_its_tab_has_its_name_and_a_product_of_it_opens(): void
    {
        $this->requireFeatures('SpecialId');
        DB::table('app_features')->updateOrInsert(['slug' => 'special_id'], ['name' => 'special_id', 'status' => 1]);
        \App\Services\AppFeatureService::forgetStatus('special_id');
        \Modules\SpecialId\Providers\SpecialIdServiceProvider::registerStoreKind();
        $this->assertTrue(StoreTypes::isOffered(25), 'precondition: the special id is a kind the store offers');
        $name = 'QA-kind-25-' . uniqid();
        $this->ware(25, $name);

        $html = $this->actingAs($this->admin(), 'admin')->get('/admin/wares')->assertOk()->getContent();

        $this->assertArrayHasKey(__('special_id'), $this->tabsOf($html));
        $this->assertSame(__('special_id'), StoreTypes::names()[25]);
        $this->actingAs($this->admin(), 'admin')->get('/admin/wares?type=25')->assertOk()->assertSee($name);
    }
}
