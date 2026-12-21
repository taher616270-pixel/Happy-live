<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Tests\Feature\Games;

use App\Features\PanelMenuGate;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * UTD Games through the REAL commands on an empty server: a scratch database with the structure of the test database
 * and none of the games tables, and a throw-away modules_statuses.json.
 *
 *   feature:install games_utd    the tables, the migrations, the menu rows, the permissions, a CLOSED switch, the app routes and the wallet callbacks
 *   feature:remove games_utd     the routes gone, the menu hidden, every table, row and coin still there
 *   feature:install again        no migration, no new row, nothing dropped
 *
 * The test database is only read; the scratch database is dropped at the end.
 */
final class GamesInstallRemoveTest extends TestCase
{
    private const GAMES_TABLES = [
        'all_games', 'coin_game_users', 'coin_game_users_archive', 'coin_game_users_daily_aggregated', 'questions',
    ];

    private const UTD_TABLES = ['game_provider_settings', 'game_processed_orders', 'percentage_games', 'percentage_game_users'];

    private const PERMISSIONS = [
        'browse-games', 'create-games', 'edit-games', 'delete-games', 'show-games', 'browse-games-access-settings', 'edit-games-access-settings',
        'browse-coin-game-users-report', 'details-switch-coin-game-users-report',
        'browse-game-settings', 'create-game-settings', 'edit-game-settings', 'delete-game-settings', 'show-game-settings',
    ];

    private const LEAVES = ['all-games', 'games-access-settings', 'coin-game-users-reports', 'game-settings'];

    private string $scratch;

    private string $dir;

    private string $source;

    /** @var array<string,float> */
    private array $seconds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->source = (string) DB::connection()->getDatabaseName();
        $this->scratch = $this->source . '_gm';
        $this->dir = sys_get_temp_dir() . '/games-trial-' . bin2hex(random_bytes(4));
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

    private function migrationsOf(string $module): array
    {
        return array_map(fn ($f) => basename($f, '.php'), glob(base_path("Modules/{$module}/Database/Migrations/*.php")) ?: []);
    }

    /**
     * A server that never had the games or the world add-on: the structure of everything, and the rows of the few
     * tables the commands read.
     */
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
            if (in_array($table, array_merge(self::GAMES_TABLES, self::UTD_TABLES), true)) {
                continue;
            }
            DB::statement("CREATE TABLE {$s}.`{$table}` LIKE {$src}.`{$table}`");
        }
        $mine = "'" . implode("','", $this->migrationsOf('GamesUtd')) . "'";
        // Every page the manifest names. The source carries the provider pages too; copied over, they would be rows
        // no record owns, and the second install would seem to add rows.
        $manifest = json_decode((string) file_get_contents(base_path('Modules/GamesUtd/feature.json')), true);
        $uris = self::LEAVES;
        foreach ($manifest['slots']['panel_menu'] as $section) {
            $uris = array_merge($uris, array_filter([$section['uri'] ?? null]), array_column($section['children'] ?? [], 'uri'));
        }
        $perm = "'" . implode("','", self::PERMISSIONS) . "'";
        $pages = "'" . implode("','", array_unique($uris)) . "'";
        foreach ([
            'migrations' => "migration NOT IN ({$mine})",
            'admin_roles' => '1=1',
            'admin_permissions' => "slug NOT IN ({$perm})",
            'admin_menu' => "title <> 'Games' AND uri NOT IN ({$pages})",
            'settings' => '1=1',
            'configs' => '1=1',
            'app_features' => "slug NOT IN ('games','games_utd')",
        ] as $table => $where) {
            DB::statement("INSERT INTO {$s}.`{$table}` SELECT * FROM {$src}.`{$table}` WHERE {$where}");
        }
        // A server that never had the games has no `users.game_id`: their own migration adds it.
        if (DB::select("SHOW COLUMNS FROM {$s}.`users` LIKE 'game_id'")) {
            DB::statement("ALTER TABLE {$s}.`users` DROP COLUMN `game_id`");
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        config(['database.connections.gm' => array_merge(config('database.connections.' . config('database.default')), ['database' => $this->scratch])]);
        DB::purge('gm');
        file_put_contents($this->dir . '/modules_statuses.json', json_encode(array_merge(
            json_decode((string) file_get_contents((string) (config('modules.activators.file.explicit') ?: base_path('modules_statuses.json'))), true),
            ['Games' => false, 'GamesUtd' => false, 'GamesWorld' => false]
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
            // The children share the cache store: a stale module switch would show in the file store.
            'CACHE_DRIVER' => 'file',
            'CACHE_STORE' => 'file',
        ], null, 600);
        $p->run();
        $this->seconds[$label] = microtime(true) - $t;
        $out = preg_replace('/^.*DEPRECATED.*$/m', '', $p->getOutput() . $p->getErrorOutput());

        return [$p->getExitCode() ?? 1, (string) $out];
    }

    /** The routes of a controller class on this boot. */
    private function routesOf(string $label, string $controller): int
    {
        [$code, $out] = $this->runArtisan($label, ['route:list', '--json']);
        $this->assertSame(0, $code, $out);
        $json = json_decode(substr($out, (int) strpos($out, '[')), true);
        $this->assertIsArray($json, 'route:list --json did not answer: ' . substr($out, 0, 300));

        return count(array_filter($json, fn ($r) => str_contains((string) ($r['action'] ?? ''), $controller)));
    }

    /** The numbers that must not move on a second install. */
    private function footprint(): array
    {
        $c = DB::connection('gm');
        $ids = $c->table('admin_permissions')->whereIn('slug', self::PERMISSIONS)->pluck('id');

        return [
            'menu' => $c->table('admin_menu')->whereIn('uri', self::LEAVES)->count() + $c->table('admin_menu')->where('title', 'Games')->count(),
            'permissions' => $ids->count(),
            'permission_types' => $c->table('permission_types')->whereIn('permission_id', $ids)->count(),
            'records' => $c->table('feature_panel_rows')->where('feature_slug', 'games_utd')->count(),
            'ran' => $c->table('migrations')->whereIn('migration', $this->migrationsOf('GamesUtd'))->count(),
            'switch_rows' => $c->table('app_features')->whereIn('slug', ['games', 'games_utd'])->count(),
        ];
    }

    private function tables(array $names): array
    {
        $out = [];
        foreach ($names as $t) {
            $out[$t] = DB::connection('gm')->getSchemaBuilder()->hasTable($t);
        }

        return $out;
    }

    private function switchOf(string $slug): int
    {
        return (int) DB::connection('gm')->table('app_features')->where('slug', $slug)->value('status');
    }

    private function modules(): array
    {
        return json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true);
    }

    public function test_install_open_remove_and_install_again_on_an_empty_server(): void
    {
        $this->buildTheEmptyServer();
        $c = DB::connection('gm');
        $play = 'Modules\\GamesUtd\\Http\\Controllers\\PlayController';
        $catalogue = 'Modules\\GamesUtd\\Http\\Controllers\\AllGameController';
        $wallet = 'Modules\\GamesUtd\\Http\\Controllers\\LeaderCCgameController';

        $this->assertSame(array_fill_keys(self::GAMES_TABLES, false), $this->tables(self::GAMES_TABLES));
        $this->assertSame(array_fill_keys(self::UTD_TABLES, false), $this->tables(self::UTD_TABLES));
        $this->assertSame(['menu' => 0, 'permissions' => 0, 'permission_types' => 0, 'records' => 0, 'ran' => 0, 'switch_rows' => 0], $this->footprint());
        $this->assertSame(0, $this->routesOf('routes (off)', 'Modules\\GamesUtd'), 'a switched-off module serves none of its routes');

        [$code, $out] = $this->runArtisan('feature:install games_utd (dry-run)', ['feature:install', 'games_utd']);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('will be created CLOSED', $out);
        $this->assertSame(count($this->migrationsOf('GamesUtd')), substr_count($out, 'migrate '), 'every migration of UTD Games is pending: ' . $out);
        $this->assertSame(array_fill_keys(self::GAMES_TABLES, false), $this->tables(self::GAMES_TABLES), 'a dry-run creates nothing');

        [$code, $out] = $this->runArtisan('feature:install games_utd --apply', ['feature:install', 'games_utd', '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame(array_fill_keys(self::GAMES_TABLES, true), $this->tables(self::GAMES_TABLES), 'the games tables exist');
        $this->assertSame(array_fill_keys(self::UTD_TABLES, true), $this->tables(self::UTD_TABLES), 'and the provider tables');
        $installed = $this->footprint();
        $this->assertSame(5, $installed['menu']);
        $this->assertSame(14, $installed['permissions']);
        $this->assertSame(14, $installed['permission_types']);
        $this->assertSame(count($this->migrationsOf('GamesUtd')), $installed['ran']);
        $this->assertSame(0, $this->switchOf('games_utd'), 'installed CLOSED');
        // The conditions page is retitled "Visibility Rules" by a later migration; the settings page is its own leaf.
        $this->assertEqualsCanonicalizing(['All Games', 'Games Settings', 'Player Reports', 'Visibility Rules'], $c->table('admin_menu')->whereIn('uri', self::LEAVES)->pluck('title')->all());
        // The games pages are ONE section called Games with its settings page last, and the switch hides the whole
        // section.
        $section = $c->table('admin_menu')->where('parent_id', 0)->where('title', 'Games')->whereNull('uri')->first();
        $this->assertNotNull($section, 'the Games section exists');
        $inside = $c->table('admin_menu')->where('parent_id', $section->id)->orderBy('order')->pluck('uri')->all();
        // The provider pages share the section; PanelSettingsLast keeps the two settings pages at the end.
        $this->assertSame(['games-access-settings', 'game-settings'], array_slice($inside, -2), 'the visibility conditions, then the settings page last');
        $this->assertEqualsCanonicalizing(['all-games', 'coin-game-users-reports', 'unmatched-game-wins', 'game-studio-held'], array_slice($inside, 0, -2), 'every other page of the feature is inside the section, before the settings');
        $this->assertSame(['all-games', 'coin-game-users-reports'], array_values(array_intersect($inside, ['all-games', 'coin-game-users-reports'])), 'the games pages keep their order');
        $this->assertSame(0, $c->table('admin_menu')->where('parent_id', 0)->whereIn('uri', self::LEAVES)->count(), 'no games page stands alone at the top of the menu');
        $recorded = $c->table('feature_panel_rows')->where(['feature_slug' => 'games_utd', 'kind' => 'menu'])->pluck('ref_key')->all();
        foreach (['section:Games', 'all-games', 'coin-game-users-reports', 'games-access-settings', 'game-settings'] as $row) {
            $this->assertContains($row, $recorded, 'the five games rows belong to the feature, so the switch hides them');
        }
        $this->assertTrue($this->modules()['GamesUtd']);
        $this->assertArrayNotHasKey('Games', array_filter($this->modules()), 'no separate games module is switched on');
        $this->assertSame(2, $this->routesOf('routes (installed)', $play), 'the 2 play routes exist on the next boot');
        $this->assertSame(2, $this->routesOf('routes (installed, catalogue)', $catalogue), 'and the 2 catalogue routes');
        $this->assertSame(6, $this->routesOf('routes (installed, wallet)', $wallet), 'and the 3 wallet callbacks on both mounts');

        [$code, $out] = $this->runArtisan('feature:open games_utd', ['feature:open', 'games_utd']);
        $this->assertSame(0, $code, $out);
        $this->assertSame(1, $this->switchOf('games_utd'));
        $user = (int) $c->table('users')->insertGetId(['coin_balance' => 123456789012]);
        $game = (int) $c->table('all_games')->insertGetId(['name' => 'g', 'name_en' => 'g', 'custom_id' => 'c1', 'type' => 3, 'is_enable' => 1]);
        $c->table('coin_game_users')->insert(['user_id' => $user, 'game_id' => $game, 'type' => 1, 'coins' => 70, 'created_at' => now(), 'updated_at' => now()]);
        $same = fn () => ['users.coin_balance' => (string) $c->table('users')->sum('coin_balance'), 'games' => $c->table('all_games')->count(), 'plays' => $c->table('coin_game_users')->count(), 'coins' => (string) $c->table('coin_game_users')->sum('coins')];
        $rows = $same();

        [$code, $out] = $this->runArtisan('feature:remove games_utd --apply', ['feature:remove', 'games_utd', '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame(array_fill_keys(self::GAMES_TABLES, true), $this->tables(self::GAMES_TABLES), 'the tables survive');
        $this->assertSame(array_fill_keys(self::UTD_TABLES, true), $this->tables(self::UTD_TABLES));
        $this->assertSame($rows, $same(), 'and so does every row and every coin');
        // The feature's panel rows (menu, permissions, their records) go with it and a reinstall plants them again;
        // migration rows and switch rows are not touched.
        $this->assertSame(array_merge($installed, ['menu' => 0, 'permissions' => 0, 'permission_types' => 0, 'records' => 0]), $this->footprint(), 'the panel rows left with the feature, nothing else was deleted');
        $this->assertFalse($this->modules()['GamesUtd']);
        $this->assertSame(0, $this->switchOf('games_utd'), 'the switch is closed');
        $this->assertSame(0, $this->routesOf('routes (removed)', 'Modules\\GamesUtd'), 'the routes are gone on the next boot');
        $this->assertSame(0, $this->hiddenMenuRows(true), 'control (module on): nothing hidden');
        $this->assertSame(0, $this->hiddenMenuRows(false), 'the menu rows left with the feature: none is left to hide');

        [$code, $out] = $this->runArtisan('feature:install games_utd again (dry-run)', ['feature:install', 'games_utd']);
        $this->assertSame(0, $code, $out);
        $this->assertSame(0, substr_count($out, 'migrate '), 'nothing is pending: the plan lists no migration: ' . $out);
        [$code, $out] = $this->runArtisan('feature:install games_utd again', ['feature:install', 'games_utd', '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame($installed, $this->footprint(), 'a second install adds no row anywhere');
        $this->assertSame($rows, $same(), 'and drops nothing');
        $this->assertSame(0, $this->switchOf('games_utd'), 'still closed: opening is the owner\'s step');
        $this->assertSame(5, $this->hiddenMenuRows(true), 'the five rows are planted again; the closed switch hides them (opening is the owner step)');
        $this->assertSame(2, $this->routesOf('routes (reinstalled)', $play));
        [$code, $out] = $this->runArtisan('migrate --pretend', ['migrate', '--pretend', '--force']);
        $this->assertStringContainsString('Nothing to migrate', $out, 'no migration is pending on the server that went through the whole trial');

        fwrite(STDERR, "\nGames timings (seconds): " . json_encode(array_map(fn ($v) => round($v, 1), $this->seconds)) . "\n");
    }

    /** How many of the feature's menu rows the gate hides, with the module on or off. */
    private function hiddenMenuRows(bool $moduleOn): int
    {
        $file = $this->dir . '/gate-statuses.json';
        file_put_contents($file, json_encode(array_merge($this->modules(), ['GamesUtd' => $moduleOn])));
        $default = DB::getDefaultConnection();
        DB::setDefaultConnection('gm');
        try {
            PanelMenuGate::useDefault(null);
            $gate = new PanelMenuGate(base_path('Modules'), $file);
            $rows = DB::connection('gm')->table('admin_menu')->whereIn('uri', self::LEAVES)->orWhere('title', 'Games')->get();

            return $rows->filter(fn ($r) => $gate->hides((array) $r))->count();
        } finally {
            DB::setDefaultConnection($default);
            PanelMenuGate::useDefault(null);
        }
    }
}
