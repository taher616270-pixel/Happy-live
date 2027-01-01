<?php

namespace Modules\Vip\Tests\Feature\Admin;

use App\Models\Admin;
use Database\Seeders\AdminMenuRebuildSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#710 (the names of the VIP privilege types), #711 (VIP products live under the VIP menu) and #712
 * (the Special ID screens are named in the panel's language).
 */
class VipPrivilegeNamesAndStoreMenuTest extends TestCase
{
    use \Modules\Vip\Tests\Support\RegistersLegacyKinds;

    use DatabaseTransactions;
    use ProvisionsAdminRbac;
    use \Modules\Vip\Tests\Support\RequiresTheStore;

    /** only the tests that read the privilege names need the store; the menu and translation tests run on the VIP alone */
    protected array $storeTests = [];

    private function admin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'vipnames-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'vipnames',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::find($id);
    }

    private function needsTheStore(): void
    {
        // the installed features, not FeatureModels: that registry is static and an earlier test in the same run may have filled it
        $this->requireFeatures('Vip', 'Mall');
    }

    /** the stored rows as the demo has them: «VIP ??????», «مركبة», «مؤثر الدخول» */
    private function levelWithBrokenStoredNames(): int
    {
        $ovip = DB::table('o_vips')->insertGetId([
            'level' => random_int(180, 250), 'name' => 'qa-710-' . uniqid(), 'price' => 100,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([[4, 'إطار'], [6, 'مركبة'], [10, 'VIP ??????'], [12, 'مؤثر الدخول'], [5, 'sound effect'], [28, 'profile frame']] as [$type, $stored]) {
            $pid = DB::table('vip_privileges')->insertGetId([
                'name' => $stored, 'title' => $stored, 'type' => $type,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('vip_prev')->insert(['o_vip_id' => $ovip, 'o_vip_privilege_id' => $pid]);
        }

        return $ovip;
    }

    /** @return string[] the text of each privilege tab */
    private function tabs(string $html): array
    {
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
        $out = [];
        foreach ((new \DOMXPath($dom))->query('//a[contains(@class,"pnl-tab")]') as $a) {
            $out[] = trim($a->textContent);
        }

        return $out;
    }

    public function test_the_level_tabs_show_the_approved_names_never_question_marks_or_a_raw_key(): void
    {
        $this->needsTheStore();
        $ovip = $this->levelWithBrokenStoredNames();
        $admin = $this->admin();

        foreach ([['ar', ['إطار الصورة الشخصية', 'الداخلة', 'أيقونة VIP', 'الوابل', 'فقاعة الدردشة', 'إطار الملف الشخصي']],
            ['en', ['Avatar Frame', 'Entrance', 'VIP Icon', 'Entrance Banner', 'Chat Bubble', 'Profile Frame']]] as [$locale, $expected]) {
            app()->setLocale($locale);
            $this->withSession(['locale' => $locale]);
            $tabs = $this->tabs($this->actingAs($admin, 'admin')->get("/admin/ovip-gift/{$ovip}?type=4")->assertOk()->getContent());

            $this->assertCount(6, $tabs, $locale);
            foreach ($expected as $name) {
                $this->assertContains($name, $tabs, "{$locale}: tab '{$name}'");
            }
            foreach ($tabs as $tab) {
                $this->assertStringNotContainsString('?', $tab, "{$locale}: a tab shows question marks");
                $this->assertDoesNotMatchRegularExpression('/^[a-z_ ]+$/', $tab, "{$locale}: a tab shows a raw key: {$tab}");
            }
        }
    }

    public function test_the_privileges_list_names_types_from_the_same_source(): void
    {
        $this->needsTheStore();
        $this->levelWithBrokenStoredNames();
        app()->setLocale('ar');
        $this->withSession(['locale' => 'ar']);
        $html = $this->actingAs($this->admin(), 'admin')->get('/admin/vip_privilege?per_page=100')->assertOk()->getContent();

        $this->assertStringContainsString('الداخلة', $html);
        $this->assertStringContainsString('أيقونة VIP', $html);
        preg_match_all('#<td[^>]*class="column-name">([^<]*)</td>#u', $html, $cells);
        $this->assertNotEmpty($cells[1]);
        foreach ($cells[1] as $cell) {
            $this->assertStringNotContainsString('?', $cell);
            $this->assertNotSame('مركبة', trim($cell));
        }
    }

    /** the VIP section is the VIP feature's own (Modules/Vip/feature.json panel_menu), no longer part of the base tree */
    private function vipSection(): array
    {
        $manifest = json_decode((string) file_get_contents(base_path('Modules/Vip/feature.json')), true);

        return $manifest['slots']['panel_menu'][0];
    }

    /** the Store section is the Mall feature's own (Modules/Mall/feature.json panel_menu) */
    private function storeSection(): array
    {
        $manifest = json_decode((string) file_get_contents(base_path('Modules/Mall/feature.json')), true);

        return collect($manifest['slots']['panel_menu'])->firstWhere('title', 'Store');
    }

    public function test_vip_wares_leave_the_store_menu_for_the_vip_menu(): void
    {
        $tree = collect(AdminMenuRebuildSeeder::tree());
        $this->assertNull($tree->firstWhere('title', 'Store'), 'the base tree has no Store section either: the Mall plants it');
        $this->assertNull($tree->firstWhere('title', 'VIP'), 'the base tree has no VIP section: the feature plants it');
        $vip = collect($this->vipSection()['children'])->firstWhere('uri', 'wares-vips');
        $this->assertSame('browse-wares-vips', $vip['permission']);
        $this->assertNotContains('wares-vips', array_column($this->storeSection()['children'], 'uri'));
    }

    public function test_the_migration_moves_the_row_keeps_its_gate_and_is_idempotent(): void
    {
        $vip = $this->section('VIP', 7);
        $store = $this->section('Store', 21);
        DB::table('admin_menu')->where('uri', 'wares-vips')->delete();
        $id = DB::table('admin_menu')->insertGetId([
            'parent_id' => $store, 'order' => 3, 'title' => 'VIP Wares', 'icon' => '•', 'uri' => 'wares-vips',
            'permission' => 'browse-wares-vips', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_menu')->where('parent_id', $vip)->where('uri', 'ovip')->delete();
        DB::table('admin_menu')->insert([
            'parent_id' => $vip, 'order' => 1, 'title' => 'VIP Levels', 'icon' => '•', 'uri' => 'ovip', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $migration = require base_path('Modules/Vip/Database/Migrations/2026_10_08_120000_move_vip_wares_under_vip_menu.php');
        $migration->up();
        $migration->up();

        $rows = DB::table('admin_menu')->where('uri', 'wares-vips')->get();
        $this->assertCount(1, $rows);
        $this->assertSame($id, (int) $rows[0]->id);
        $this->assertSame($vip, (int) $rows[0]->parent_id);
        $this->assertSame('browse-wares-vips', $rows[0]->permission);
        $this->assertSame(2, (int) $rows[0]->order, 'right after VIP Levels');
    }

    public function test_the_sidebar_names_of_the_vip_section_are_translated_in_arabic(): void
    {
        $ar = json_decode(file_get_contents(base_path('Modules/Vip/Resources/lang/ar.json')), true);

        $sections = ['VIP' => array_column($this->vipSection()['children'], 'title')];
        foreach ($sections as $section => $titles) {
            foreach ($titles as $title) {
                $this->assertNotEmpty($ar[$title] ?? null, "{$section} > {$title} has no Arabic name");
                $this->assertDoesNotMatchRegularExpression(
                    '/^[A-Za-z _-]+$/',
                    $ar[$title],
                    "{$section} > {$title}: the Arabic menu shows raw English '{$ar[$title]}'"
                );
            }
        }
    }

    private function section(string $title, int $order): int
    {
        $id = DB::table('admin_menu')->where('parent_id', 0)->where('title', $title)->whereNull('uri')->value('id');

        return (int) ($id ?: DB::table('admin_menu')->insertGetId([
            'parent_id' => 0, 'order' => $order, 'title' => $title, 'icon' => 'fa-x', 'uri' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]));
    }
}
