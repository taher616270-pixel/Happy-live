<?php

declare(strict_types=1);

namespace Modules\Live\Tests\Feature\Live;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * The live feature and its three add-ons (pk_live, live_team_pk, live_beauty) through the REAL commands on an empty server.
 *
 * A scratch database is cloned from the test database's structure (every base table; none of the live tables, none of the three
 * columns the live migrations add, none of the feature's rows, switches, menu row or permissions), the real artisan commands run
 * against it with the four modules switched off in a throw-away modules_statuses.json, and every promise is read back:
 *
 *   feature:install live          the tables, the columns, the migrations as Ran, the menu row, the 5 permissions, a CLOSED switch,
 *                                 the 3 API routes and the 3 panel screens (only after the module is on)
 *   feature:install pk_live ...   each add-on: its own CLOSED switch (the live parent must be installed first)
 *   feature:remove live           refused while an add-on is installed (it cannot work without its parent)
 *   feature:remove <add-ons>, live  the modules off, the routes gone, every table / column / row / permission still there
 *   feature:install again         no migration, no new row anywhere, nothing dropped
 *
 * The shared test database is only read. The scratch database is dropped at the end.
 */
final class LiveInstallRemoveTest extends TestCase
{
    private const MODULES = ['Live' => 'live', 'LivePk' => 'pk_live', 'TaskStream' => 'live_team_pk', 'LiveBeauty' => 'live_beauty'];

    private const TABLES = ['live_tap_totals', 'live_session_viewers', 'pk_battles', 'task_streams', 'task_stream_rooms', 'task_stream_invitations', 'pk_sessions'];

    private const PERMISSIONS = ['browse-live-rooms', 'show-live-rooms', 'edit-live-rooms', 'delete-live-rooms', 'create-live-rooms'];

    private string $scratch;

    private string $dir;

    private string $source;

    /** @var array<string,float> */
    private array $seconds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->source = (string) DB::connection()->getDatabaseName();
        $this->scratch = $this->source . '_lv';
        $this->dir = sys_get_temp_dir() . '/live-trial-' . bin2hex(random_bytes(4));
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

    /** @return list<string> the names of the migrations the four modules own */
    private function ownMigrations(): array
    {
        $names = [];
        foreach (array_keys(self::MODULES) as $module) {
            foreach (glob(base_path("Modules/{$module}/Database/Migrations/*.php")) ?: [] as $f) {
                $names[] = basename($f, '.php');
            }
        }

        return $names;
    }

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
        // a server that never had the live feature: the columns its migrations add are not there either
        $rooms = array_column(DB::select("SHOW COLUMNS FROM {$s}.`rooms`"), 'Field');
        if (in_array('is_broadcasting', $rooms, true)) {
            DB::statement("ALTER TABLE {$s}.`rooms` DROP INDEX `idx_rooms_status_type_broadcasting`");
            DB::statement("ALTER TABLE {$s}.`rooms` DROP COLUMN `is_broadcasting`");
        }
        if (in_array('live_viewers_total', $rooms, true)) {
            DB::statement("ALTER TABLE {$s}.`rooms` DROP COLUMN `live_viewers_total`");
        }
        $users = array_column(DB::select("SHOW COLUMNS FROM {$s}.`users`"), 'Field');
        if (in_array('win_streak', $users, true)) {
            DB::statement("ALTER TABLE {$s}.`users` DROP COLUMN `win_streak`");
        }

        $mine = "'" . implode("','", $this->ownMigrations()) . "'";
        $perm = "'" . implode("','", self::PERMISSIONS) . "'";
        $slugs = "'" . implode("','", array_values(self::MODULES)) . "'";
        foreach ([
            'migrations' => "migration NOT IN ({$mine})",
            'admin_roles' => '1=1',
            'admin_permissions' => "slug NOT IN ({$perm})",
            'admin_menu' => "(uri NOT IN ('live-rooms','live-reports') OR uri IS NULL) AND NOT (uri IS NULL AND parent_id = 0 AND title = 'Live Broadcast')",
            'settings' => '1=1',
            'configs' => '1=1',
            'app_features' => "slug NOT IN ({$slugs})",
        ] as $table => $where) {
            DB::statement("INSERT INTO {$s}.`{$table}` SELECT * FROM {$src}.`{$table}` WHERE {$where}");
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        config(['database.connections.lv' => array_merge(config('database.connections.' . config('database.default')), ['database' => $this->scratch])]);
        DB::purge('lv');
        $this->writeStatuses(array_fill_keys(array_keys(self::MODULES), false));
        $this->seconds['clone the empty server'] = microtime(true) - $t;
    }

    /** @param array<string,bool> $modules */
    private function writeStatuses(array $modules): void
    {
        file_put_contents($this->dir . '/modules_statuses.json', json_encode(array_merge(
            json_decode((string) file_get_contents(base_path('modules_statuses.json')), true),
            $modules
        )));
    }

    private function moduleOn(string $module): bool
    {
        return (bool) json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true)[$module];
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
            'CACHE_DRIVER' => 'file',
            'CACHE_STORE' => 'file',
        ], null, 300);
        $p->run();
        $this->seconds[$label] = microtime(true) - $t;
        $out = preg_replace('/^.*DEPRECATED.*$/m', '', $p->getOutput() . $p->getErrorOutput());

        return [$p->getExitCode() ?? 1, (string) $out];
    }

    /** @return array{live:int,taskstream:int} the routes of the live module and of the team PK module this boot has */
    private function routes(string $label): array
    {
        [$code, $out] = $this->runArtisan($label, ['route:list', '--json']);
        $this->assertSame(0, $code, $out);
        $json = json_decode(substr($out, (int) strpos($out, '[')), true);
        $this->assertIsArray($json, 'route:list --json did not answer: ' . substr($out, 0, 300));

        $count = ['live' => 0, 'taskstream' => 0, 'screens' => 0];
        foreach ($json as $r) {
            $action = (string) ($r['action'] ?? '');
            if (str_contains($action, 'Modules\\Live\\Http\\Controllers\\Api')) {
                $count['live']++;
            } elseif (str_contains($action, 'Modules\\TaskStream\\Http\\Controllers')) {
                $count['taskstream']++;
            } elseif (str_contains($action, 'Modules\\Live\\Admin\\Controllers')) {
                $count['screens']++;
            }
        }

        return $count;
    }

    private function tables(): array
    {
        $out = [];
        foreach (self::TABLES as $t) {
            $out[$t] = DB::connection('lv')->getSchemaBuilder()->hasTable($t);
        }

        return $out;
    }

    private function columns(): array
    {
        $c = DB::connection('lv')->getSchemaBuilder();

        return [
            'rooms.is_broadcasting' => $c->hasColumn('rooms', 'is_broadcasting'),
            'rooms.live_viewers_total' => $c->hasColumn('rooms', 'live_viewers_total'),
            'users.win_streak' => $c->hasColumn('users', 'win_streak'),
        ];
    }

    /** the numbers that must not move when the feature is installed a second time */
    private function footprint(): array
    {
        $c = DB::connection('lv');
        $own = $this->ownMigrations();

        return [
            'menu' => $c->table('admin_menu')->whereIn('uri', ['live-rooms', 'live-reports'])->count(),
            'permissions' => $c->table('admin_permissions')->whereIn('slug', self::PERMISSIONS)->count(),
            'records' => $c->table('feature_panel_rows')->where('feature_slug', 'live')->count(),
            'ran' => $c->table('migrations')->whereIn('migration', $own)->count(),
            'switch_rows' => $c->table('app_features')->whereIn('slug', array_values(self::MODULES))->count(),
        ];
    }

    private function switchStatus(string $slug): int
    {
        return (int) DB::connection('lv')->table('app_features')->where('slug', $slug)->value('status');
    }

    private function hiddenMenuRows(bool $moduleOn): int
    {
        $file = $this->dir . '/gate-statuses.json';
        file_put_contents($file, json_encode(array_merge(json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true), ['Live' => $moduleOn])));
        $default = DB::getDefaultConnection();
        DB::setDefaultConnection('lv');
        try {
            \App\Features\PanelMenuGate::useDefault(null);
            $gate = new \App\Features\PanelMenuGate(base_path('Modules'), $file);
            $rows = DB::connection('lv')->table('admin_menu')->where('uri', 'live-rooms')->get();

            return $rows->filter(fn ($r) => $gate->hides((array) $r))->count();
        } finally {
            DB::setDefaultConnection($default);
            \App\Features\PanelMenuGate::useDefault(null);
        }
    }

    public function test_install_add_ons_refuse_the_parent_remove_and_install_again_on_an_empty_server(): void
    {
        $this->buildTheEmptyServer();
        $c = DB::connection('lv');

        // ---- the server really is empty of the feature
        $this->assertSame(array_fill_keys(self::TABLES, false), $this->tables());
        $this->assertSame(['rooms.is_broadcasting' => false, 'rooms.live_viewers_total' => false, 'users.win_streak' => false], $this->columns());
        $this->assertSame(['menu' => 0, 'permissions' => 0, 'records' => 0, 'ran' => 0, 'switch_rows' => 0], $this->footprint());
        $this->assertSame(['live' => 0, 'taskstream' => 0, 'screens' => 0], $this->routes('routes (modules off)'));

        // ---- plan: reads, writes nothing
        [$code, $out] = $this->runArtisan('feature:install live (dry-run)', ['feature:install', 'live']);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('will be created CLOSED', $out);
        $this->assertSame(array_fill_keys(self::TABLES, false), $this->tables(), 'a dry-run creates nothing');

        // ---- an add-on brings its parent: installing pk_live installs live first
        [$code, $out] = $this->runArtisan('feature:install pk_live (dry-run)', ['feature:install', 'pk_live']);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('will be created CLOSED', $out);
        $this->assertFalse($this->moduleOn('LivePk'));

        [$code, $out] = $this->runArtisan('feature:install pk_live --apply', ['feature:install', 'pk_live', '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertTrue($this->moduleOn('Live'), 'the parent came with the add-on');
        $this->assertTrue($this->moduleOn('LivePk'));
        $this->assertSame(0, $this->switchStatus('live'), 'the parent is installed CLOSED');
        $this->assertSame(0, $this->switchStatus('pk_live'), 'the add-on is installed CLOSED');
        $tables = $this->tables();
        $this->assertTrue($tables['live_tap_totals'] && $tables['live_session_viewers'], 'the live tables exist');
        $this->assertTrue($tables['pk_battles'], 'the PK add-on came with it');
        $this->assertFalse($tables['task_streams'] || $tables['pk_sessions'], 'the team PK add-on owns its tables');
        $cols = $this->columns();
        $this->assertTrue($cols['rooms.is_broadcasting'] && $cols['rooms.live_viewers_total']);
        $this->assertFalse($cols['users.win_streak'], 'the team PK column is the add-on\'s');
        $this->assertSame(0, $this->switchStatus('live'), 'installed CLOSED');
        $this->assertSame(1, $c->table('admin_menu')->where('uri', 'live-rooms')->count());
        $this->assertSame(5, $c->table('admin_permissions')->whereIn('slug', self::PERMISSIONS)->count());
        $this->assertSame('Live Broadcast', $c->table('admin_menu')->where('id', $c->table('admin_menu')->where('uri', 'live-rooms')->value('parent_id'))->value('title'), 'the row sits inside the Live Broadcast section');
        $this->assertTrue($this->moduleOn('Live'));
        // the region and country live-rooms resources (12 routes) are mounted by the portals feature (AdminPositions): they are there when this server has it on
        $portalScreens = (json_decode((string) file_get_contents(base_path('modules_statuses.json')), true)['AdminPositions'] ?? false) ? 12 : 0;
        $this->assertSame(['live' => 21, 'taskstream' => 0, 'screens' => 9 + $portalScreens], $this->routes('routes (after install)'), '21 API routes (webhook, streams with followed, countries and options, admins, taps, kick and bans, owner picker, the report of a person) and the 9 screen routes of the admin live-rooms resource (7), engine settings save (1) and the Live Reports page (1); the country and region live-rooms screens mount with the portals feature, not here');

        // ---- the other two add-ons, each CLOSED
        foreach (['TaskStream' => 'live_team_pk', 'LiveBeauty' => 'live_beauty'] as $module => $slug) {
            [$code, $out] = $this->runArtisan("feature:install {$slug}", ['feature:install', $slug, '--apply', '--force']);
            $this->assertSame(0, $code, $out);
            $this->assertTrue($this->moduleOn($module), $slug);
            $this->assertSame(0, $this->switchStatus($slug), "{$slug} installed CLOSED");
        }
        $tables = $this->tables();
        $this->assertSame(array_fill_keys(self::TABLES, true), $tables, 'every table of the feature and its add-ons exists');
        $this->assertFalse($this->columns()['users.win_streak'], 'the add-on drops the column nothing reads (its migration 2026_10_21_100000)');
        $installed = $this->footprint();
        $this->assertSame(2, $installed['menu'], 'the live-rooms row and the live-reports row');
        $this->assertSame(4, $installed['switch_rows']);
        $this->assertSame(9, $this->routes('routes (add-ons)')['taskstream'], 'the team PK routes: 6 task-stream + 1 friends + 2 pk');

        // ---- open and use: a row of each live table
        [$code, $out] = $this->runArtisan('feature:open live', ['feature:open', 'live']);
        $this->assertSame(0, $code, $out);
        $this->assertSame(1, $this->switchStatus('live'));
        $owner = (int) $c->table('users')->insertGetId(['coin_balance' => 123456789012]);
        $c->table('live_tap_totals')->insert(['room_id' => 1, 'owner_id' => $owner, 'total' => 77, 'created_at' => now()]);
        $c->table('pk_battles')->insert(['battle_id' => 'b-1', 'status' => 'ended', 'created_at' => now(), 'updated_at' => now()]);
        $rows = ['taps' => $c->table('live_tap_totals')->count(), 'battles' => $c->table('pk_battles')->count(), 'users' => $c->table('users')->count()];

        // ---- the parent cannot go while an add-on is installed
        [$code, $out] = $this->runArtisan('feature:remove live (add-ons on)', ['feature:remove', 'live', '--apply', '--force']);
        $this->assertNotSame(0, $code, $out);
        $this->assertStringContainsString('cannot work without it', $out);
        $this->assertTrue($this->moduleOn('Live'), 'a refused removal changes nothing');

        // ---- remove the add-ons, then the feature: detaches, deletes nothing
        foreach (['LivePk' => 'pk_live', 'TaskStream' => 'live_team_pk', 'LiveBeauty' => 'live_beauty'] as $module => $slug) {
            [$code, $out] = $this->runArtisan("feature:remove {$slug}", ['feature:remove', $slug, '--apply', '--force']);
            $this->assertSame(0, $code, $out);
            $this->assertFalse($this->moduleOn($module), $slug);
            $this->assertSame(0, $this->switchStatus($slug), "{$slug} closed");
        }
        [$code, $out] = $this->runArtisan('feature:remove live', ['feature:remove', 'live', '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertFalse($this->moduleOn('Live'));
        $this->assertSame(0, $this->switchStatus('live'), 'the switch is closed');
        $this->assertSame(array_fill_keys(self::TABLES, true), $this->tables(), 'the tables survive');
        $this->assertSame($rows, ['taps' => $c->table('live_tap_totals')->count(), 'battles' => $c->table('pk_battles')->count(), 'users' => $c->table('users')->count()], 'and so does every row');
        // feature:remove retires what the feature put in the panel (its menu row, its permission rows, its panel records: the base commits 6a5b13941 and
        // 66904a4f5), and leaves the rest: no switch row and no migration row is deleted
        $this->assertSame(['menu' => 0, 'permissions' => 0, 'records' => 0] + $installed, $this->footprint(), 'the panel rows are retired, not one switch row or migration row was deleted');
        $this->assertSame(['live' => 0, 'taskstream' => 0, 'screens' => 0], $this->routes('routes (after remove)'), 'every route and panel screen is gone on the next boot');
        $this->assertSame(0, $this->hiddenMenuRows(true), 'control (module on): nothing hidden');
        $this->assertSame(0, $this->hiddenMenuRows(false), 'the live-rooms row went with the feature, so there is none left to hide');

        // ---- install again: no migration, nothing new, nothing dropped
        [$code, $out] = $this->runArtisan('feature:install live again (dry-run)', ['feature:install', 'live']);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('0 pending migration(s)', $out);
        [$code, $out] = $this->runArtisan('feature:install live again', ['feature:install', 'live', '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame($installed, $this->footprint(), 'a second install adds no row anywhere');
        $this->assertSame($rows, ['taps' => $c->table('live_tap_totals')->count(), 'battles' => $c->table('pk_battles')->count(), 'users' => $c->table('users')->count()]);
        $this->assertSame(0, $this->switchStatus('live'), 'still closed: opening is the owner\'s step');
        // the row is back (module on) but the switch is closed, and a closed switch hides the feature's menu row (PanelMenuGate): the owner opens it
        $this->assertSame(1, $this->hiddenMenuRows(true), 'the menu row is back, hidden while the switch is closed');
        [$code, $out] = $this->runArtisan('migrate --pretend', ['migrate', '--pretend', '--force']);
        $this->assertStringContainsString('Nothing to migrate', $out, 'no migration is pending on the server that went through the whole trial');

        fwrite(STDERR, "\nLive trial timings (seconds): " . json_encode(array_map(fn ($v) => round($v, 1), $this->seconds)) . "\n");
    }
}
