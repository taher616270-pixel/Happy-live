<?php

namespace Modules\Mall\Tests\Feature\Admin;

use App\Facades\CustomNotification;
use App\Models\Admin;
use Modules\Mall\Services\StoreTypes;
use Database\Seeders\AdminMenuRebuildSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#714: "Wares" and "Ware Management" were two screens over the `wares` table. /admin/wares is
 * the one "Products" screen (a tab per store kind, from StoreTypes); the old ware-management addresses redirect to it.
 */
class ProductsScreenIsOneTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Http::fake(['*' => Http::response([], 200)]);
        CustomNotification::spy();
    }

    private function admin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'pr714-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'pr714',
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

    public function test_the_old_ware_management_addresses_redirect_to_the_products_screen(): void
    {
        $admin = $this->admin();
        $id = $this->ware(4, 'QA-714-old-link');
        $wares = url('admin/wares');

        $get = fn (string $path) => $this->actingAs($admin, 'admin')->get($path);

        $get('/admin/ware-management')->assertStatus(302)->assertRedirect($wares);
        $get('/admin/ware-management/12')->assertStatus(302)->assertRedirect($wares . '?type=12');
        $get('/admin/ware-management?type=7')->assertStatus(302)->assertRedirect($wares . '?type=7');
        $get('/admin/ware-managements/create/5')->assertStatus(302)->assertRedirect($wares . '/create?type=5');
        $get("/admin/ware-management/{$id}/edit")->assertStatus(302)->assertRedirect($wares . "/{$id}/edit");
        $get('/admin/ware-management?type=7%27%3Cscript%3E')->assertStatus(302)->assertRedirect($wares);

        $this->actingAs($admin, 'admin')->post('/admin/ware-management', ['name' => 'x'])
            ->assertStatus(308)->assertRedirect($wares);
    }

    public function test_every_store_kind_has_a_tab_and_the_tab_lists_that_kind_only(): void
    {
        $admin = $this->admin();
        $wabbleName = 'QA-714-wabble-' . uniqid();
        $waveName = 'QA-714-wave-' . uniqid();
        $this->ware(12, $wabbleName);
        $this->ware(7, $waveName);

        $html = $this->actingAs($admin, 'admin')->get('/admin/wares')->assertOk()->getContent();
        $doc = new \DOMDocument();
        @$doc->loadHTML('<?xml encoding="utf-8"?>' . $html);
        $tabs = [];
        foreach ((new \DOMXPath($doc))->query('//div[contains(@class,"pnl-tabs--pill")]/a') as $a) {
            $tabs[trim($a->textContent)] = $a->getAttribute('href');
        }
        $this->assertCount(1 + count(StoreTypes::names()), $tabs, 'All + one tab per kind the store offers');
        foreach (StoreTypes::names() as $type => $name) {
            $this->assertArrayHasKey($name, $tabs, "kind {$type} has no tab");
            $this->assertStringContainsString('type=' . $type, $tabs[$name]);
        }


        $only12 = $this->actingAs($admin, 'admin')->get('/admin/wares?type=12')->assertOk()->getContent();
        $this->assertStringContainsString($wabbleName, $only12, 'the wabble tab lists wabbles');
        $this->assertStringNotContainsString($waveName, $only12, 'and only wabbles');

        $only7 = $this->actingAs($admin, 'admin')->get('/admin/wares?type=7')->assertOk()->getContent();
        $this->assertStringContainsString($waveName, $only7, 'the speech wave tab lists speech waves');
        $this->assertStringNotContainsString($wabbleName, $only7);
    }

    public function test_the_create_form_opens_on_the_kind_of_the_tab_and_has_the_buy_level_field_only_while_a_gate_is_registered(): void
    {
        // the "buy with a level" field is the gate a feature registers (mall.buy_gate): the store alone has none, so a stand-in gate is registered here
        $admin = $this->admin();
        \App\Admin\Support\PanelSlots::forget('mall.buy_gate', 'test');

        $html = $this->actingAs($admin, 'admin')->get('/admin/wares/create?type=12')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<option value="12"[^>]*selected#', $html);
        if (\Modules\Mall\Admin\Controllers\WareController::buyGate() === null) {
            $this->assertDoesNotMatchRegularExpression('#name="level"#', $html, 'no gate installed: the store has no buy-with-level field');
        }

        \App\Admin\Support\PanelSlots::register('mall.buy_gate', 'test', 'mall', ['label' => 'level', 'levels' => fn () => [3, 1, 3]]);
        try {
            $html = $this->actingAs($admin, 'admin')->get('/admin/wares/create?type=12')->assertOk()->getContent();
            $this->assertMatchesRegularExpression('#name="level"#', $html, 'a gate is registered: the buy-with-level field shows');
        } finally {
            \App\Admin\Support\PanelSlots::forget('mall.buy_gate', 'test');
        }
    }

    public function test_a_product_with_no_picture_is_refused_and_one_with_a_picture_is_saved(): void
    {
        Storage::fake('admin');
        $admin = $this->admin();
        $name = 'QA-714-nopic-' . uniqid();
        $form = ['type' => 5, 'get_type' => 4, 'price' => 10, 'expire' => 7, 'enable' => 'on'];

        $this->actingAs($admin, 'admin')->post('/admin/wares', ['name' => $name] + $form);
        $this->assertSame(0, DB::table('wares')->where('name', $name)->count(), 'no picture: refused');

        $named = $name . '-with';
        $this->actingAs($admin, 'admin')->post('/admin/wares', ['name' => $named, 'show_img' => UploadedFile::fake()->image('p.png', 10, 10)] + $form);
        $this->assertSame(1, DB::table('wares')->where('name', $named)->count(), 'control: a picture saves');
    }

    public function test_an_inline_edit_changes_only_the_name_and_the_price(): void
    {
        $admin = $this->admin();
        $id = $this->ware(4, 'QA-714-inline');
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];

        $this->actingAs($admin, 'admin')->putJson("/admin/wares/{$id}", ['_editable' => 1, 'name' => 'level', 'value' => 9], $ajax)
            ->assertJson(['status' => false]);
        $this->assertSame(0, (int) DB::table('wares')->where('id', $id)->value('level'));

        $this->actingAs($admin, 'admin')->putJson("/admin/wares/{$id}", ['_editable' => 1, 'name' => 'price', 'value' => 321], $ajax)
            ->assertJson(['status' => true]);
        $this->assertSame(321, (int) DB::table('wares')->where('id', $id)->value('price'));
    }

    public function test_the_menu_has_one_products_row_and_no_ware_management_row(): void
    {
        $store = \Modules\Mall\Tests\Support\StoreMenu::read();

        $this->assertSame('wares', $store['children']['Products'] ?? null);
        $this->assertNotContains('ware-management', $store['children']);
        $this->assertArrayNotHasKey('Wares', $store['children']);
    }
}
