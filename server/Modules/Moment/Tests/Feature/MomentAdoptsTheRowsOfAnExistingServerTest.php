<?php

declare(strict_types=1);

namespace Modules\Moment\Tests\Feature;

use App\Features\PanelMenuGate;
use Database\Seeders\PermissionTypeSeeder;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A server that already has the Moments menu section, its pages and its permissions (written by the base seeders before they moved
 * into the feature) must not lose them. The module's own migration records those rows as the feature's, and from then on
 *  - PermissionTypeSeeder, which truncates permission_types, gets the admin types of the moments permissions back (they stay in the
 *    role editor and in the roles that were saved), and
 *  - the menu gate hides the section and its pages while the module is switched off.
 *
 * Runs the real seeder without a transaction (it TRUNCATEs); every row it plants is taken back exactly.
 */
final class MomentAdoptsTheRowsOfAnExistingServerTest extends TestCase
{
    private const SLUG = 'moments';

    private const LEAVES = [
        ['Moments List', 'moments', 'browse-moment'],
    ];

    /** @var array{permissions: list<int>, types: list<int>, menu: list<int>} */
    private array $planted = ['permissions' => [], 'types' => [], 'menu' => []];

    /** @var list<array<string, mixed>> */
    private array $panelRowsBefore = [];

    private string $statuses = '';

    /** @var array<string,mixed>|null the switch row as the test found it */
    private ?array $switchBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->panelRowsBefore = DB::table('feature_panel_rows')->where('feature_slug', self::SLUG)->get()->map(fn ($r) => (array) $r)->all();
        $row = DB::table('app_features')->where('slug', self::SLUG)->first();
        $this->switchBefore = $row === null ? null : (array) $row;

        foreach ($this->permissions() as $slug) {
            $id = DB::table('admin_permissions')->where('slug', $slug)->value('id');
            if ($id === null) {
                $id = DB::table('admin_permissions')->insertGetId([
                    'name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'category' => 'Moment',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->planted['permissions'][] = (int) $id;
            }
            if (! DB::table('permission_types')->where('permission_id', $id)->where('type', 'admin')->exists()) {
                DB::table('permission_types')->insert(['permission_id' => $id, 'type' => 'admin', 'created_at' => now(), 'updated_at' => now()]);
                $this->planted['types'][] = (int) $id;
            }
        }

        $section = DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Moments')->whereNull('uri')->value('id');
        if ($section === null) {
            $section = DB::table('admin_menu')->insertGetId([
                'parent_id' => 0, 'order' => (int) DB::table('admin_menu')->where('parent_id', 0)->max('order') + 1, 'title' => 'Moments',
                'icon' => 'fa-picture-o', 'uri' => null, 'permission' => null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->planted['menu'][] = (int) $section;
        }
        foreach (self::LEAVES as $i => [$title, $uri, $permission]) {
            if (! DB::table('admin_menu')->where('uri', $uri)->exists()) {
                $this->planted['menu'][] = (int) DB::table('admin_menu')->insertGetId([
                    'parent_id' => $section, 'order' => $i + 1, 'title' => $title, 'icon' => 'fa-bars', 'uri' => $uri,
                    'permission' => $permission, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    protected function tearDown(): void
    {
        $p = $this->planted;
        if ($p['permissions'] !== []) {
            DB::table('permission_types')->whereIn('permission_id', $p['permissions'])->delete();
            DB::table('admin_role_permissions')->whereIn('permission_id', $p['permissions'])->delete();
            DB::table('admin_permissions')->whereIn('id', $p['permissions'])->delete();
        }
        if ($p['types'] !== []) {
            DB::table('permission_types')->whereIn('permission_id', $p['types'])->where('type', 'admin')->delete();
        }
        if ($p['menu'] !== []) {
            DB::table('admin_menu')->whereIn('id', $p['menu'])->delete();
        }
        DB::table('feature_panel_rows')->where('feature_slug', self::SLUG)->delete();
        foreach ($this->panelRowsBefore as $row) {
            DB::table('feature_panel_rows')->insert($row);
        }
        DB::table('app_features')->where('slug', self::SLUG)->delete();
        if ($this->switchBefore !== null) {
            DB::table('app_features')->insert($this->switchBefore);
        }
        PanelMenuGate::useDefault(null);
        if ($this->statuses !== '') {
            @unlink($this->statuses);
        }
        parent::tearDown();
    }

    private function permissions(): array
    {
        $json = json_decode((string) file_get_contents(base_path('Modules/Moment/feature.json')), true);

        return array_map(fn ($p) => $p['key'], $json['slots']['panel_permissions']);
    }

    private function migration(string $file): object
    {
        return require base_path('Modules/Moment/Database/Migrations/' . $file . '.php');
    }

    private function typed(): array
    {
        $slugs = DB::table('permission_types')->join('admin_permissions', 'admin_permissions.id', '=', 'permission_types.permission_id')
            ->whereIn('admin_permissions.slug', $this->permissions())->where('permission_types.type', 'admin')->pluck('admin_permissions.slug')->all();
        sort($slugs);

        return $slugs;
    }

    public function test_the_rows_an_old_server_has_keep_their_types_through_the_seeder_and_the_menu_hides_with_the_module(): void
    {
        $expected = $this->permissions();
        sort($expected);
        $this->assertSame($expected, $this->typed(), 'precondition: the moments permissions are typed');

        DB::table('feature_panel_rows')->where('feature_slug', self::SLUG)->delete();
        $this->migration('2026_10_19_100000_record_the_moment_panel_rows_that_already_exist')->up();
        // the settings permissions are recorded only where the server still has them (an old server keeps them; a clean install never had them)
        $kept = DB::table('admin_permissions')->whereIn('slug', ['browse-moment-settings', 'edit-moment-settings'])->count();
        $this->assertSame(count($expected) + $kept + 2, DB::table('feature_panel_rows')->where('feature_slug', self::SLUG)->count(), 'every permission, the section and the page are recorded');

        (new PermissionTypeSeeder())->run();
        $this->assertSame($expected, $this->typed(), 'after the seeder emptied permission_types the recorded permissions are typed again');

        $this->statuses = tempnam(sys_get_temp_dir(), 'statuses');
        $all = json_decode((string) file_get_contents(base_path('modules_statuses.json')), true);
        $section = (int) DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Moments')->whereNull('uri')->value('id');
        $leaf = DB::table('admin_menu')->where('uri', 'moments')->first(['id', 'uri']);

        file_put_contents($this->statuses, json_encode(['Moment' => false] + $all));
        $off = new PanelMenuGate(base_path('Modules'), $this->statuses);
        $this->assertTrue($off->hides(['id' => $section, 'title' => 'Moments', 'uri' => '']), 'the section hides while the module is off');
        $this->assertTrue($off->hides(['id' => (int) $leaf->id, 'uri' => 'moments']), 'and so does a page of it');

        file_put_contents($this->statuses, json_encode(['Moment' => true] + $all));
        $on = new PanelMenuGate(base_path('Modules'), $this->statuses);
        $this->assertFalse($on->hides(['id' => $section, 'title' => 'Moments', 'uri' => '']), 'and shows again when it is back');
    }

    public function test_the_base_row_that_sits_on_a_recorded_id_is_not_hidden(): void
    {
        $this->migration('2026_10_19_100000_record_the_moment_panel_rows_that_already_exist')->up();
        $this->statuses = tempnam(sys_get_temp_dir(), 'statuses');
        file_put_contents($this->statuses, json_encode(['Moment' => false] + json_decode((string) file_get_contents(base_path('modules_statuses.json')), true)));
        $section = (int) DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Moments')->whereNull('uri')->value('id');

        $gate = new PanelMenuGate(base_path('Modules'), $this->statuses);

        $this->assertFalse($gate->hides(['id' => $section, 'title' => 'Some Other Section', 'uri' => '']), 'a different row on that id (seeders reuse ids) is not the feature\'s');
    }
}
