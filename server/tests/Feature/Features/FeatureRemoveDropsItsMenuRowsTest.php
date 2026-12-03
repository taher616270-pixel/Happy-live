<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\FeatureInstaller;
use App\Features\FeatureRemover;
use App\Features\PanelMenuGate;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A removed feature has no owner any more, so the sidebar can no longer tell its rows from a closed feature's and drew them with a link that
 * answers 404. Nothing of an uninstalled feature appears in the panel: feature:remove deletes the feature's own menu rows (the ones it planted
 * and the ones its feature.json names), the role links to them, and a section left empty. Reinstalling plants them again. Tables stay.
 */
final class FeatureRemoveDropsItsMenuRowsTest extends TestCase
{
    use DatabaseTransactions;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        PanelMenuGate::useDefault(null);
        $this->root = sys_get_temp_dir() . '/feature-remove-menu-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/Modules/RmMenu', 0777, true);
        file_put_contents($this->root . '/Modules/RmMenu/feature.json', json_encode([
            'contract' => '2.1', 'slug' => 'rmmenu', 'kind' => 'feature', 'version' => '1.0.0',
            'name' => ['key' => 'rmmenu::feature.name'], 'description' => ['key' => 'rmmenu::feature.description'],
            'slots' => ['panel_menu' => [['title' => 'RM Section', 'icon' => 'fa-flask', 'children' => [
                ['title' => 'RM Planted', 'uri' => 'rmmenu/planted', 'permission' => 'rmmenu.view'],
                ['title' => 'RM Seeded', 'uri' => 'rmmenu/seeded', 'permission' => 'rmmenu.view'],
            ]]], 'panel_permissions' => [['key' => 'rmmenu.view']]],
        ]));
        \Tests\Support\FeatureFixture::complete($this->root . '/Modules/RmMenu');
        file_put_contents($this->root . '/modules_statuses.json', '{}');
    }

    protected function tearDown(): void
    {
        foreach (['/Modules/RmMenu/feature.json', '/modules_statuses.json', '/modules_statuses.json.lock'] as $f) {
            @unlink($this->root . $f);
        }
        @rmdir($this->root . '/Modules/RmMenu');
        @rmdir($this->root . '/Modules');
        @rmdir($this->root);
        parent::tearDown();
    }

    private function install(): void
    {
        $installer = new FeatureInstaller($this->root . '/Modules', $this->root . '/modules_statuses.json');
        $plan = $installer->plan('rmmenu');
        $this->assertSame([], $plan['errors']);
        $installer->apply($plan);
    }

    private function remove(): void
    {
        (new FeatureRemover($this->root . '/Modules', $this->root . '/modules_statuses.json', $this->root . '/features.php'))->apply('rmmenu', false);
    }

    private function menuId(string $uri): ?int
    {
        $id = DB::table('admin_menu')->where('uri', $uri)->value('id');

        return $id === null ? null : (int) $id;
    }

    public function test_remove_deletes_its_menu_rows_their_role_links_and_the_empty_section_and_reinstall_puts_them_back(): void
    {
        // one row a seeder planted before the install (not recorded as the feature's), one the install plants
        $seededId = (int) DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 999, 'title' => 'RM Seeded', 'icon' => 'fa-bars', 'uri' => 'rmmenu/seeded', 'created_at' => now(), 'updated_at' => now()]);
        $stranger = (int) DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 998, 'title' => 'Not ours', 'icon' => 'fa-bars', 'uri' => 'rmmenu-stranger', 'created_at' => now(), 'updated_at' => now()]);
        $roleId = (int) DB::table('admin_roles')->insertGetId(['name' => 'rm menu role', 'slug' => 'rm-menu-role-' . bin2hex(random_bytes(3)), 'created_at' => now(), 'updated_at' => now()]);

        $this->install();
        $plantedId = $this->menuId('rmmenu/planted');
        $this->assertNotNull($plantedId, 'the install planted its row');
        foreach ([$seededId, $plantedId, $stranger] as $id) {
            DB::table('admin_role_menu')->insert(['role_id' => $roleId, 'menu_id' => $id]);
        }
        $sectionId = (int) DB::table('admin_menu')->where('parent_id', 0)->where('title', 'RM Section')->whereNull('uri')->value('id');
        $this->assertGreaterThan(0, $sectionId);

        $this->remove();

        $this->assertNull($this->menuId('rmmenu/planted'), 'the planted row is gone');
        $this->assertNull($this->menuId('rmmenu/seeded'), 'the row feature.json names is gone even though a seeder made it');
        $this->assertFalse(DB::table('admin_menu')->where('id', $sectionId)->exists(), 'the section left empty is gone');
        $this->assertNotNull($this->menuId('rmmenu-stranger'), 'a row the feature never named stays');
        $this->assertSame([$stranger], DB::table('admin_role_menu')->where('role_id', $roleId)->pluck('menu_id')->map(fn ($v) => (int) $v)->all(), 'only the role links of its rows went');

        $this->install();
        $this->assertNotNull($this->menuId('rmmenu/planted'), 'reinstalling plants the rows again');
        $this->assertNotNull($this->menuId('rmmenu/seeded'));
    }

    public function test_a_section_that_still_holds_another_features_row_stays(): void
    {
        $this->install();
        $sectionId = (int) DB::table('admin_menu')->where('parent_id', 0)->where('title', 'RM Section')->value('id');
        DB::table('admin_menu')->insert(['parent_id' => $sectionId, 'order' => 50, 'title' => 'Other', 'icon' => 'fa-bars', 'uri' => 'rmmenu-other', 'created_at' => now(), 'updated_at' => now()]);

        $this->remove();

        $this->assertTrue(DB::table('admin_menu')->where('id', $sectionId)->exists());
        $this->assertNotNull($this->menuId('rmmenu-other'));
        $this->assertNull($this->menuId('rmmenu/planted'));
    }
}
