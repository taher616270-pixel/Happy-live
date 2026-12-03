<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature;

use App\Features\PanelMenuGate;
use Database\Seeders\PermissionTypeSeeder;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A server that already has the banner menu pages and permissions (written by the base seeders before they moved into the
 * feature) must not lose them. The module's own migration records those rows as the feature's, and from then on
 *  - PermissionTypeSeeder, which truncates permission_types, gets the types of the permissions back (they stay in the role
 *    editor and in the roles that were saved), and
 *  - the menu gate hides the three pages while the module is switched off, but NOT the section "Banners & Splash": the base
 *    keeps it, the official messages live in it.
 *
 * Runs the real seeder without a transaction (it TRUNCATEs), like FeaturePermissionsSurviveTheSeederTest.
 */
final class BannersAdoptTheRowsOfAnExistingServerTest extends TestCase
{
    private const SLUG = 'banners_splash';

    private string $statuses = '';

    /** what this test planted as the old server's seeders would have, so it can take it away again (a base without the feature has none) */
    private array $plantedMenu = [];
    private array $plantedPermissions = [];
    private array $recordsBefore = [];

    protected function tearDown(): void
    {
        PanelMenuGate::useDefault(null);
        DB::table('permission_types')->whereIn('permission_id', $this->plantedPermissions)->delete();
        DB::table('admin_permissions')->whereIn('id', $this->plantedPermissions)->delete();
        DB::table('admin_menu')->whereIn('id', $this->plantedMenu)->delete();
        DB::table('feature_panel_rows')->where('feature_slug', self::SLUG)->delete();
        foreach ($this->recordsBefore as $row) {
            DB::table('feature_panel_rows')->insert((array) $row);
        }
        if ($this->statuses !== '') {
            @unlink($this->statuses);
        }
        parent::tearDown();
    }

    private function migration(): object
    {
        return require base_path('Modules/Banners/Database/Migrations/2026_10_18_100000_record_the_banner_panel_rows_that_already_exist.php');
    }

    /** @return list<string> */
    private function permissions(): array
    {
        return array_column(json_decode((string) file_get_contents(base_path('Modules/Banners/feature.json')), true)['slots']['panel_permissions'], 'key');
    }

    private function typed(): array
    {
        return DB::table('permission_types')->join('admin_permissions', 'admin_permissions.id', '=', 'permission_types.permission_id')
            ->whereIn('admin_permissions.slug', $this->permissions())->orderBy('admin_permissions.slug')->orderBy('permission_types.type')
            ->get(['admin_permissions.slug', 'permission_types.type'])->map(fn ($r) => $r->slug . ':' . $r->type)->all();
    }

    /** the old server: its base seeders planted the permissions and their types, on a fresh test database they are not there until something plants them */
    private function plantWhatTheOldSeedersPlanted(): void
    {
        $declared = json_decode((string) file_get_contents(base_path('Modules/Banners/feature.json')), true)['slots']['panel_permissions'];

        foreach ($declared as $p) {
            $id = DB::table('admin_permissions')->where('slug', $p['key'])->value('id');
            if ($id === null) {
                $id = DB::table('admin_permissions')->insertGetId(['name' => $p['key'], 'slug' => $p['key'], 'created_at' => now(), 'updated_at' => now()]);
                $this->plantedPermissions[] = $id;
            }

            foreach ($p['default_positions'] ?? ['admin'] as $pos) {
                if (! DB::table('permission_types')->where('permission_id', $id)->where('type', $pos)->exists()) {
                    DB::table('permission_types')->insert(['permission_id' => $id, 'type' => $pos, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        }

        $section = (int) DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Banners & Splash')->whereNull('uri')->value('id');
        foreach (['home_carousels' => 'browse-banner', 'home-carousel-settings' => 'browse-banner', 'banners' => 'browse-splash'] as $uri => $permission) {
            if (! DB::table('admin_menu')->where('uri', $uri)->exists()) {
                $this->plantedMenu[] = DB::table('admin_menu')->insertGetId(['parent_id' => $section, 'order' => 1, 'title' => $uri, 'icon' => '', 'uri' => $uri, 'permission' => $permission, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function test_the_rows_an_old_server_has_keep_their_types_through_the_seeder_and_the_pages_hide_with_the_module(): void
    {
        $this->recordsBefore = DB::table('feature_panel_rows')->where('feature_slug', self::SLUG)->get()->all();
        $this->plantWhatTheOldSeedersPlanted();
        $before = $this->typed();
        $this->assertNotEmpty($before, 'precondition: the test database has the banner permissions typed');
        $this->assertCount(count($this->permissions()), array_unique(array_map(fn ($x) => explode(':', $x)[0], $before)));

        // the old server: the rows exist, nothing records them as the feature's
        DB::table('feature_panel_rows')->where('feature_slug', self::SLUG)->delete();
        $this->migration()->up();
        $this->assertSame(count($this->permissions()) + 3, DB::table('feature_panel_rows')->where('feature_slug', self::SLUG)->count(), 'the permissions and the three pages are recorded, the section is not');
        $this->assertSame(0, DB::table('feature_panel_rows')->where('feature_slug', self::SLUG)->where('ref_key', 'like', 'section:%')->count());

        (new PermissionTypeSeeder())->run();
        $this->assertSame($before, $this->typed(), 'after the seeder emptied permission_types the recorded permissions are typed again, positions and all');

        $this->statuses = tempnam(sys_get_temp_dir(), 'statuses');
        $all = json_decode((string) file_get_contents(base_path('modules_statuses.json')), true);
        $section = (int) DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Banners & Splash')->whereNull('uri')->value('id');
        $official = DB::table('admin_menu')->where('uri', 'official_msgs')->first(['id', 'uri']);
        $leaf = DB::table('admin_menu')->where('uri', 'banners')->first(['id', 'uri']);

        file_put_contents($this->statuses, json_encode(['Banners' => false] + $all));
        $off = new PanelMenuGate(base_path('Modules'), $this->statuses);
        $this->assertTrue($off->hides(['id' => (int) $leaf->id, 'uri' => 'banners']), 'a page of the feature hides while the module is off');
        $this->assertFalse($off->hides(['id' => $section, 'title' => 'Banners & Splash', 'uri' => '']), 'the section stays: the base keeps it');
        if ($official !== null) {  // a base that carries the official messages page keeps it too (it is another feature's)
            $this->assertFalse($off->hides(['id' => (int) $official->id, 'uri' => 'official_msgs']), 'and so do the official messages in it');
        }

        file_put_contents($this->statuses, json_encode(['Banners' => true] + $all));
        $on = new PanelMenuGate(base_path('Modules'), $this->statuses);
        $this->assertFalse($on->hides(['id' => (int) $leaf->id, 'uri' => 'banners']), 'and the page shows again when it is back');
    }
}
