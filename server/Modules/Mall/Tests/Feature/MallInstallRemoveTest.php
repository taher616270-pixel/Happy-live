<?php

declare(strict_types=1);

namespace Modules\Mall\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * The store and the special id through the REAL commands on an empty server (the lucky box trial, for a feature with add-ons).
 *
 * A scratch database is cloned from the test database's structure (every base table, none of the special id's two tables, none of the
 * store's rows: menu, permissions, switches), the commands run against it with both modules off in a throw-away modules_statuses.json, and
 * every promise is read back from that database and from the router of a fresh boot:
 *
 *   feature:install special_id   brings its parent (the store) with it: the special id is nothing without it
 *   feature:install mall         the Store menu (3 leaves), the 13 permissions, a CLOSED switch, the 4 store routes (the entrance banners' list too) - and none of the special id's
 *   feature:install special_id   its CLOSED switch, its routes, its two tables and 4 menu leaves and 14 permissions
 *   feature:remove mall --cascade  everything off again: no store route at all, no menu row and no permission of the two features left (removal deletes them, and a reinstall plants them again);
 *                                  the tables, the data, the CLOSED switch rows and the settings stay
 *
 * The shared test database is only read. The scratch database is dropped at the end.
 */
final class MallInstallRemoveTest extends TestCase
{
    private const MODULES = ['Mall', 'SpecialId'];

    private const ADDONS = ['special_id'];

    private const SWITCHES = ['mall', 'special_id'];

    private const TABLES = ['special_id_categories', 'special_id_histories'];

    private const LEAVES = ['wares', 'store-types', 'wares_dedicate', 'special-id-categories', 'uid_dedicate', 'special-wares', 'special-histories'];

    /** controller class => the uris it must serve exactly once each once installed */
    private const ROUTES = [
        'Modules\\Mall\\Http\\Controllers\\Api\\MallController' => ['mall/wares', 'mall/buy', 'mall/send'],
        'Modules\\Mall\\Http\\Controllers\\Api\\WabbleController' => ['mall/wabbleAll'],
        'Modules\\SpecialId\\Http\\Controllers\\Api\\SpecialIdCategoryController' => ['special-id-categories'],
        'Modules\\SpecialId\\Http\\Controllers\\Api\\SpecialIdController' => ['buy-special-id', 'use-special-id', 'send-special-id', 'my-special-ids'],
    ];

    private string $scratch;

    private string $dir;

    private string $source;

    /** @var list<string> */
    private array $permissions = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->source = (string) DB::connection()->getDatabaseName();
        $this->scratch = $this->source . '_mk';
        $this->dir = sys_get_temp_dir() . '/mall-trial-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0777, true);
        foreach (['Mall', 'SpecialId'] as $module) {
            $manifest = json_decode((string) file_get_contents(base_path("Modules/{$module}/feature.json")), true);
            $this->permissions = array_merge($this->permissions, array_column($manifest['slots']['panel_permissions'], 'key'));
        }
    }

    protected function tearDown(): void
    {
        DB::statement('DROP DATABASE IF EXISTS `' . $this->scratch . '`');
        $this->rm($this->dir);
        parent::tearDown();
    }

    private function rm(string $p): void
    {
        if (is_dir($p)) {
            foreach (scandir($p) as $f) {
                if ($f !== '.' && $f !== '..') {
                    $this->rm($p . '/' . $f);
                }
            }
            @rmdir($p);
        } elseif (is_file($p)) {
            @unlink($p);
        }
    }

    private function buildTheEmptyServer(): void
    {
        DB::statement('DROP DATABASE IF EXISTS `' . $this->scratch . '`');
        DB::statement('CREATE DATABASE `' . $this->scratch . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $s = '`' . $this->scratch . '`';
        $src = '`' . $this->source . '`';
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach (DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $row) {
            $table = (string) array_values((array) $row)[0];
            if (in_array($table, array_merge(self::TABLES, ['user_ware', 'special_id_frams']), true)) {
                continue;
            }
            DB::statement("CREATE TABLE {$s}.`{$table}` LIKE {$src}.`{$table}`");
        }
        $mine = [];
        // the bag's original migrations (the wares table and its columns, listed as legacy_migrations) stay recorded: the table is copied above
        $bagLegacy = (array) (json_decode((string) file_get_contents(base_path('Modules/Mall/feature.json')), true)['slots']['data']['legacy_migrations'] ?? []);
        foreach (self::MODULES as $module) {
            foreach (glob(base_path("Modules/{$module}/Database/Migrations/*.php")) ?: [] as $f) {
                $name = basename($f, '.php');
                if ($module === 'Mall' && (in_array($name, $bagLegacy, true) || str_contains($name, '_replays_'))) {   // a replay re-applies a fix to a table the copy already has fixed
                    continue;
                }
                $mine[] = $name;
            }
        }
        $in = "'" . implode("','", $mine) . "'";
        $perm = "'" . implode("','", $this->permissions) . "'";
        $leaves = "'" . implode("','", self::LEAVES) . "'";
        $switches = "'" . implode("','", self::SWITCHES) . "'";
        foreach ([
            'migrations' => "migration NOT IN ({$in})",
            'admin_roles' => '1=1',
            'admin_permissions' => "slug NOT IN ({$perm})",
            'admin_menu' => "title <> 'Store' AND uri NOT IN ({$leaves})",
            'settings' => '1=1',
            'configs' => "name <> 'mall_types'",
            'app_features' => "slug NOT IN ({$switches})",
        ] as $table => $where) {
            DB::statement("INSERT INTO {$s}.`{$table}` SELECT * FROM {$src}.`{$table}` WHERE {$where}");
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        config(['database.connections.mk' => array_merge(config('database.connections.' . config('database.default')), ['database' => $this->scratch])]);
        DB::purge('mk');
        $statuses = json_decode((string) file_get_contents(base_path('modules_statuses.json')), true);
        foreach (self::MODULES as $module) {
            $statuses[$module] = false;
        }
        file_put_contents($this->dir . '/modules_statuses.json', json_encode($statuses));
    }

    /** @return array{0:int,1:string} */
    private function runArtisan(array $args): array
    {
        $p = new Process(array_merge([PHP_BINARY, base_path('artisan')], $args), base_path(), [
            'DB_DATABASE' => $this->scratch,
            'APP_ENV' => 'testing',
            ...$this->childCacheEnv(),
            'MODULES_STATUSES_FILE' => $this->dir . '/modules_statuses.json',
            'CACHE_DRIVER' => 'file',
            'CACHE_STORE' => 'file',
        ], null, 600);
        $p->run();

        return [$p->getExitCode() ?? 1, (string) preg_replace('/^.*DEPRECATED.*$/m', '', $p->getOutput() . $p->getErrorOutput())];
    }

    /** @return array<string,int> controller => how many of the store's routes of it this boot has */
    private function routes(): array
    {
        [$code, $out] = $this->runArtisan(['route:list', '--json']);
        $this->assertSame(0, $code, $out);
        $json = json_decode(substr($out, (int) strpos($out, '[')), true);
        $this->assertIsArray($json);
        $counts = [];
        foreach (self::ROUTES as $controller => $uris) {
            $mine = array_values(array_filter($json, fn ($r) => str_contains((string) ($r['action'] ?? ''), $controller . '@')));
            if ($mine !== []) {
                foreach ($uris as $uri) {
                    $this->assertCount(1, array_filter($mine, fn ($r) => str_ends_with(ltrim((string) $r['uri'], '/'), $uri)), "{$uri} exactly once");
                }
            }
            $counts[$controller] = count($mine);
        }

        return $counts;
    }

    private function footprint(): array
    {
        $c = DB::connection('mk');
        $ids = $c->table('admin_permissions')->whereIn('slug', $this->permissions)->pluck('id');

        return [
            'menu' => $c->table('admin_menu')->whereIn('uri', self::LEAVES)->count() + $c->table('admin_menu')->where('title', 'Store')->count(),
            'permissions' => $ids->count(),
            'permission_types' => $c->table('permission_types')->whereIn('permission_id', $ids)->count(),
            'records' => $c->table('feature_panel_rows')->whereIn('feature_slug', self::SWITCHES)->count(),
            'switch_rows' => $c->table('app_features')->whereIn('slug', self::SWITCHES)->count(),
        ];
    }

    private function tables(): array
    {
        $out = [];
        foreach (self::TABLES as $t) {
            $out[$t] = DB::connection('mk')->getSchemaBuilder()->hasTable($t);
        }

        return $out;
    }

    public function test_the_store_and_its_addons_install_and_remove_on_an_empty_server(): void
    {
        $this->buildTheEmptyServer();
        $c = DB::connection('mk');
        $none = array_fill_keys(array_keys(self::ROUTES), 0);

        // ---- the server really is empty of the store
        $this->assertSame(array_fill_keys(self::TABLES, false), $this->tables());
        $this->assertSame(['menu' => 0, 'permissions' => 0, 'permission_types' => 0, 'records' => 0, 'switch_rows' => 0], $this->footprint());
        $this->assertSame($none, $this->routes(), 'with both modules off no store route exists');

        // ---- the special id installs alone (it has its own table; it does not bring the store)
        [$code, $out] = $this->runArtisan(['feature:install', 'special_id', '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('installed: special_id', $out);

        // ---- the store is there (and installing it again is harmless)
        [$code, $out] = $this->runArtisan(['feature:install', 'mall', '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $footprint = $this->footprint();
        $this->assertSame(8, $footprint['menu'], 'the Store section and its 7 leaves (the special id was installed first)');
        $this->assertSame(count($this->permissions), $footprint['permissions'], 'the 13 of the store and the 14 of the special id');
        $this->assertSame(count($this->permissions), $footprint['permission_types']);
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', 'mall')->value('status'), 'installed CLOSED');
        $routes = $this->routes();
        $this->assertSame(3, $routes['Modules\\Mall\\Http\\Controllers\\Api\\MallController']);
        $this->assertSame(1, $routes['Modules\\Mall\\Http\\Controllers\\Api\\WabbleController']);

        // ---- the add-ons, one by one
        foreach (self::ADDONS as $slug) {
            [$code, $out] = $this->runArtisan(['feature:install', $slug, '--apply', '--force']);
            $this->assertSame(0, $code, "{$slug}: " . $out);
            $this->assertSame(0, (int) $c->table('app_features')->where('slug', $slug)->value('status'), "{$slug} installed CLOSED");
        }
        $this->assertSame(array_fill_keys(self::TABLES, true), $this->tables(), 'the special id brought its two tables');
        $installed = $this->footprint();
        $this->assertSame(8, $installed['menu'], 'the Store section and its 7 leaves');
        $this->assertSame(count($this->permissions), $installed['permissions']);
        $this->assertSame(2, $installed['switch_rows']);
        $routes = $this->routes();
        $this->assertSame([3, 1, 1, 5], array_values($routes));

        // ---- remove the store: the special id does not need it, so it stays
        [$code, $out] = $this->runArtisan(['feature:remove', 'mall', '--cascade', '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $statuses = json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true);
        $this->assertFalse($statuses['Mall'], 'Mall is off');
        $this->assertTrue($statuses['SpecialId'], 'the special id does not depend on the store');
        $this->assertSame([0, 0, 1, 5], array_values($this->routes()), 'every store route is gone on the next boot, the special id keeps its own');

        // ---- remove the special id
        [$code, $out] = $this->runArtisan(['feature:remove', 'special_id', '--cascade', '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $statuses = json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true);
        foreach (self::MODULES as $module) {
            $this->assertFalse($statuses[$module], "{$module} is off");
        }
        $this->assertSame(array_fill_keys(self::TABLES, true), $this->tables(), 'the tables survive');
        $left = $this->footprint();
        $this->assertSame(0, $left['menu'], 'the removed features leave no menu row');
        $this->assertSame(0, $left['permissions'], 'and no permission row');
        $this->assertSame(0, $left['permission_types'], 'nor a permission type');
        $this->assertSame($installed['switch_rows'], $left['switch_rows'], 'the switch rows stay');
        $this->assertSame(0, (int) DB::connection('mk')->table('app_features')->whereIn('slug', self::SWITCHES)->where('status', '!=', 0)->count(), 'closed');
        $this->assertSame($none, $this->routes(), 'every route is gone on the next boot');
    }
}
