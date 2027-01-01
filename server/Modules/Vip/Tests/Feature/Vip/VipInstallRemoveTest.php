<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Vip;

use App\Features\PanelMenuGate;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * The VIP feature through the REAL commands on an empty server (same trial as the lucky box's).
 *
 * A scratch database is cloned from the test database's structure (every base table, none of the six VIP tables, none of its
 * panel rows), the real artisan commands run against it with the module switched off in a throw-away modules_statuses.json, and
 * every promise of "one command installs it, one command removes it" is read back:
 *
 *   feature:install   the 6 tables, the migrations as Ran, the menu rows, the 23 permissions, a CLOSED switch ('vip'),
 *                     the API routes (only after the module is on)
 *   feature:remove    the module off, the routes gone, the switch closed, the menu rows hidden - and every table, row,
 *                     permission still there
 *   feature:install   again: no migration, no new row anywhere, nothing dropped, the menu back
 *
 * The shared test database is only read. The scratch database is dropped at the end.
 */
final class VipInstallRemoveTest extends TestCase
{
    private const SLUG = 'vip';

    private const MODULE = 'Vip';

    private const TABLES = ['o_vips', 'users_vips', 'vip_privileges', 'vip_prev', 'user_privilege_switches'];

    private const PERMISSIONS = [
        'browse-VIPs', 'create-VIPs', 'edit-VIPs', 'delete-VIPs', 'show-VIPs',
        'browse-vip-gift', 'create-vip-gift', 'edit-vip-gift', 'delete-vip-gift',
        'browse-vip-privilege', 'create-vip-privilege', 'edit-vip-privilege', 'delete-vip-privilege', 'show-vip-privilege',
        'browse-ovip-settings', 'edit-ovip-settings',
        'browse-wares-vips', 'create-wares-vips', 'edit-wares-vips', 'delete-wares-vips', 'show-wares-vips',
        'browse-gift-VIP', 'gift-switch-gift-VIP',
    ];

    private const LEAVES = ['vip_privilege', 'vips_dedicate', 'ovip', 'wares-vips', 'ovip-settings'];

    /** the app routes of the feature: GET list, user/list, theme-settings; POST buyVip, use, send-to-user */
    private const API_URIS = ['vips/theme-settings', 'vips/list', 'vips/user/list', 'vips/buyVip', 'vips/use', 'vips/send-to-user', 'vips/settings', 'vips/settings/switch', 'vips/gifts', 'vips/recipient'];

    /** moved in from the base in round 2: they alter base tables, so the cloned base already carries what they add (users.vip, indexes) */
    private const FROM_THE_BASE = [
        '2023_02_11_140722_add_vip_to_users_expire_to_ovip', '2024_03_27_123147_add_exp_to_o_vips',
        '2025_08_31_122929_add_receive_type_to_packs_and_users_vips_tables', '2026_05_04_075938_add_performance_indexes_to_tables', '2026_05_10_130200_add_missing_indexes',
    ];

    private string $scratch;

    private string $dir;

    private string $source;

    /** @var array<string,float> */
    private array $seconds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->source = (string) DB::connection()->getDatabaseName();
        $this->scratch = $this->source . '_i3';
        $this->dir = sys_get_temp_dir() . '/vip-trial-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0777, true);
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

    // ------------------------------------------------------------------ the scratch server

    /** the base as a server that never had the feature: structure of everything, rows of the few tables the commands read */
    private function buildTheEmptyServer(): void
    {
        $t = microtime(true);
        DB::statement('DROP DATABASE IF EXISTS `' . $this->scratch . '`');
        DB::statement('CREATE DATABASE `' . $this->scratch . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $s = '`' . $this->scratch . '`';
        $src = '`' . $this->source . '`';
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach (DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $row) {
            $table = (string) array_values((array) $row)[0];
            if (in_array($table, self::TABLES, true)) {
                continue;
            }
            DB::statement("CREATE TABLE {$s}.`{$table}` LIKE {$src}.`{$table}`");
        }
        $mine = array_map(fn ($f) => basename($f, '.php'), glob(base_path('Modules/Vip/Database/Migrations/*.php')) ?: []);
        $in = "'" . implode("','", array_diff($mine, self::FROM_THE_BASE)) . "'";
        $perm = "'" . implode("','", self::PERMISSIONS) . "'";
        foreach ([
            'migrations' => "migration NOT IN ({$in})",
            'admin_roles' => '1=1',
            'admin_permissions' => "slug NOT IN ({$perm})",
            'admin_menu' => "title <> 'VIP' AND uri NOT IN ('vip_privilege','vips_dedicate','ovip','wares-vips','ovip-settings')",
            'settings' => '1=1',
            'app_features' => "slug <> '" . self::SLUG . "'",
        ] as $table => $where) {
            DB::statement("INSERT INTO {$s}.`{$table}` SELECT * FROM {$src}.`{$table}` WHERE {$where}");
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        config(['database.connections.i3' => array_merge(config('database.connections.' . config('database.default')), ['database' => $this->scratch])]);
        DB::purge('i3');
        file_put_contents($this->dir . '/modules_statuses.json', json_encode(array_merge(
            json_decode((string) file_get_contents(base_path('modules_statuses.json')), true),
            [self::MODULE => false]
        )));
        $this->seconds['clone the empty server'] = microtime(true) - $t;
    }

    /** @return array{0:int,1:string} exit code and the output, against the scratch server */
    private function runArtisan(string $label, array $args): array
    {
        $t = microtime(true);
        $p = new Process(array_merge([PHP_BINARY, base_path('artisan')], $args), base_path(), [
            'DB_DATABASE' => $this->scratch,
            'APP_ENV' => 'testing',
            ...$this->childCacheEnv(),
            'MODULES_STATUSES_FILE' => $this->dir . '/modules_statuses.json',
            // the children share the cache store with each other: the file store is where a stale module switch would show
            'CACHE_DRIVER' => 'file',
            'CACHE_STORE' => 'file',
        ], null, 300);
        $p->run();
        $this->seconds[$label] = microtime(true) - $t;
        $out = preg_replace('/^.*DEPRECATED.*$/m', '', $p->getOutput() . $p->getErrorOutput());

        return [$p->getExitCode() ?? 1, (string) $out];
    }

    /** the VIP api routes this boot has (the controller's own class is the identity, not the uri) */
    private function routes(string $label): int
    {
        [$code, $out] = $this->runArtisan($label, ['route:list', '--json']);
        $this->assertSame(0, $code, $out);
        $json = json_decode(substr($out, (int) strpos($out, '[')), true);
        $this->assertIsArray($json, 'route:list --json did not answer: ' . substr($out, 0, 300));

        $mine = array_values(array_filter($json, fn ($r) => str_contains((string) ($r['action'] ?? ''), 'Modules\\Vip\\Http\\Controllers\\Api\\VipController')));
        if ($mine !== []) {
            // the count alone would pass with 10 wrong routes: every one of the 10 URLs must be there, each exactly once
            foreach (self::API_URIS as $uri) {
                $this->assertCount(1, array_filter($mine, fn ($r) => str_ends_with(ltrim((string) $r['uri'], '/'), $uri)), "route {$uri}: " . $label);
            }
        }

        return count($mine);
    }

    private function migrations(): int
    {
        return count(glob(base_path('Modules/Vip/Database/Migrations/*.php')) ?: []);
    }

    /** the panel routes the feature's own screens add (ovip, vip_privilege, ware-gifts ...): the VIP controllers other than the app api one */
    private function panelRoutes(string $label): int
    {
        [$code, $out] = $this->runArtisan($label, ['route:list', '--json']);
        $this->assertSame(0, $code, $out);
        $json = json_decode(substr($out, (int) strpos($out, '[')), true);
        $this->assertIsArray($json);

        return count(array_filter($json, fn ($r) => str_contains((string) ($r['action'] ?? ''), 'Modules\\Vip\\Http\\Controllers\\web\\')
            || str_contains((string) ($r['action'] ?? ''), 'Modules\\Vip\\Admin\\Controllers\\')));
    }

    /** the numbers that must not move when the feature is installed a second time */
    private function footprint(): array
    {
        $c = DB::connection('i3');

        return [
            'menu' => $c->table('admin_menu')->whereIn('uri', self::LEAVES)->count() + $c->table('admin_menu')->where('title', 'VIP')->count(),
            'permissions' => $c->table('admin_permissions')->whereIn('slug', self::PERMISSIONS)->count(),
            'permission_types' => $c->table('permission_types')->whereIn('permission_id', $c->table('admin_permissions')->whereIn('slug', self::PERMISSIONS)->pluck('id'))->count(),
            'records' => $c->table('feature_panel_rows')->where('feature_slug', self::SLUG)->count(),
            'ran' => $c->table('migrations')->whereIn('migration', array_map(fn ($f) => basename($f, '.php'), glob(base_path('Modules/Vip/Database/Migrations/*.php')) ?: []))->count(),
            'switch_rows' => $c->table('app_features')->where('slug', self::SLUG)->count(),
        ];
    }

    private function tables(): array
    {
        $out = [];
        foreach (self::TABLES as $t) {
            $out[$t] = DB::connection('i3')->getSchemaBuilder()->hasTable($t);
        }

        return $out;
    }

    public function test_install_open_remove_and_install_again_on_an_empty_server(): void
    {
        $this->buildTheEmptyServer();
        $c = DB::connection('i3');

        // ---- the server really is empty of the feature
        $this->assertSame(array_fill_keys(self::TABLES, false), $this->tables());
        $this->assertSame(['menu' => 0, 'permissions' => 0, 'permission_types' => 0, 'records' => 0, 'ran' => count(self::FROM_THE_BASE), 'switch_rows' => 0], $this->footprint());
        $this->assertSame(0, $this->routes('routes (module off)'), 'a switched-off module serves none of the 10 routes');

        // ---- plan: reads, writes nothing
        [$code, $out] = $this->runArtisan('feature:install (dry-run)', ['feature:install', self::SLUG]);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('will be created CLOSED', $out);
        $this->assertSame($this->migrations() - count(self::FROM_THE_BASE), substr_count($out, 'migrate '), 'every migration of the module that is not already in the cloned base is pending: ' . $out);
        $this->assertSame(array_fill_keys(self::TABLES, false), $this->tables(), 'a dry-run creates nothing');

        // ---- install
        [$code, $out] = $this->runArtisan('feature:install --apply', ['feature:install', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame(array_fill_keys(self::TABLES, true), $this->tables(), 'all six tables exist');
        $installed = $this->footprint();
        $this->assertSame(['menu' => 6, 'permissions' => 23, 'permission_types' => 23, 'records' => 29, 'ran' => $this->migrations(), 'switch_rows' => 1], $installed, 'the whole panel of the feature, planted by the command');
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'), 'installed CLOSED');
        $this->assertEqualsCanonicalizing(['VIP Privileges', 'VIP Dedicate', 'VIP Levels', 'VIP Wares', 'VIP Settings'], $c->table('admin_menu')->whereIn('uri', self::LEAVES)->pluck('title')->all());
        $this->assertTrue(json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true)[self::MODULE]);
        $this->assertSame(10, $this->routes('routes (after install)'), 'the 10 vips/* routes exist on the next boot');
        $this->assertGreaterThan(0, $this->panelRoutes('panel routes (after install)'), 'the panel screens are routed by the feature, not by a Routes/web.php');

        // ---- open, use: a row of each table (a user holds the FK)
        [$code, $out] = $this->runArtisan('feature:open', ['feature:open', self::SLUG]);
        $this->assertSame(0, $code, $out);
        $this->assertSame(1, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'));
        $user = (int) $c->table('users')->insertGetId([]);
        $c->table('o_vips')->insert(['level' => 99, 'name' => 'trial', 'price' => 10]);
        $rows = ['users' => $c->table('users')->count(), 'tiers' => $c->table('o_vips')->count()];

        // ---- remove: detaches the module and takes ITS panel rows (menu, permissions, records) away; the tables and every data row stay
        [$code, $out] = $this->runArtisan('feature:remove --apply', ['feature:remove', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame(array_fill_keys(self::TABLES, true), $this->tables(), 'the tables survive');
        $this->assertSame($rows, ['users' => $c->table('users')->count(), 'tiers' => $c->table('o_vips')->count()], 'and so does every row');
        // edit-ovip-settings is the Levels feature's permission too (its settings screen checks it): a permission another installed feature declares stays when this one is removed
        $this->assertSame(['menu' => 0, 'permissions' => 1, 'permission_types' => 1, 'records' => 0] + $installed, $this->footprint(), 'the panel rows go with the removal, the migrations stay Ran and the switch row stays');
        $this->assertFalse(json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true)[self::MODULE]);
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'), 'the switch is closed');
        $this->assertSame(0, $this->routes('routes (after remove)'), 'the 10 routes are gone on the next boot');
        $this->assertSame(0, $this->panelRoutes('panel routes (after remove)'), 'and so are the panel screens');
        $this->assertSame(0, $this->hiddenMenuRows(true), 'nothing of the feature is left in the menu to hide');

        // ---- install again: no migration, nothing new, nothing dropped, the data and the menu are back
        [$code, $out] = $this->runArtisan('feature:install again (dry-run)', ['feature:install', self::SLUG]);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('0 pending migration(s)', $out);
        $this->assertSame(0, substr_count($out, 'migrate '), 'nothing is pending: the plan lists no migration: ' . $out);
        [$code, $out] = $this->runArtisan('feature:install again', ['feature:install', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        // the Levels feature owns edit-ovip-settings too, and it stayed through the removal: the reinstall finds it there and records no second owner of it
        $this->assertSame(array_merge($installed, ['records' => $installed['records'] - 1]), $this->footprint(), 'a second install adds no row anywhere');
        $this->assertSame($rows, ['users' => $c->table('users')->count(), 'tiers' => $c->table('o_vips')->count()], 'and drops nothing');
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'), 'still closed: opening is the owner\'s step');
        $this->assertSame(0, $this->hiddenMenuRows(true), 'the menu is visible again');
        $this->assertSame(10, $this->routes('routes (after reinstall)'));
        $this->assertGreaterThan(0, $this->panelRoutes('panel routes (after reinstall)'));
        [$code, $out] = $this->runArtisan('migrate --pretend', ['migrate', '--pretend', '--force']);
        $this->assertStringContainsString('Nothing to migrate', $out, 'no migration is pending on the server that went through the whole trial');

        fwrite(STDERR, "\nI3 timings (seconds): " . json_encode(array_map(fn ($v) => round($v, 1), $this->seconds)) . "\n");
    }

    /** how many of the feature's menu rows the gate hides, with the module on or off in the scratch statuses file */
    private function hiddenMenuRows(bool $moduleOn): int
    {
        $file = $this->dir . '/gate-statuses.json';
        file_put_contents($file, json_encode(array_merge(json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true), [self::MODULE => $moduleOn])));
        $default = DB::getDefaultConnection();
        DB::setDefaultConnection('i3');
        // the gate also hides the rows of a feature whose switch is closed: the control asks with the switch open, the hidden case with it closed
        \Illuminate\Support\Facades\Cache::forever('app_feature_status_' . self::SLUG, $moduleOn);
        \App\Support\FeatureSwitch::flush();
        try {
            PanelMenuGate::useDefault(null);
            $gate = new PanelMenuGate(base_path('Modules'), $file);
            $rows = DB::connection('i3')->table('admin_menu')->whereIn('uri', self::LEAVES)->orWhere('title', 'VIP')->get();

            return $rows->filter(fn ($r) => $gate->hides((array) $r))->count();
        } finally {
            \Illuminate\Support\Facades\Cache::forget('app_feature_status_' . self::SLUG);
            \App\Support\FeatureSwitch::flush();
            DB::setDefaultConnection($default);
            PanelMenuGate::useDefault(null);
        }
    }
}
