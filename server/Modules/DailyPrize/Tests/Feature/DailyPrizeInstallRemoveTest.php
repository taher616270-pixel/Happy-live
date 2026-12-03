<?php

declare(strict_types=1);

namespace Modules\DailyPrize\Tests\Feature;

use App\Features\PanelMenuGate;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * The daily prize (daily_prize) and its add-on, the daily tasks (daily_tasks), through the REAL commands on an empty server.
 *
 * A scratch database is cloned from the test database's structure (every base table, none of the two features' tables,
 * none of their panel rows), the real artisan commands run against it with both modules switched off in a throw-away
 * modules_statuses.json, and every promise of "one command installs it, one command removes it" is read back from that
 * database and from the router of a fresh boot:
 *
 *   feature:install daily_prize   4 tables, the migrations as Ran, the Weekly Check-in menu row in its own section, 10 permissions, a CLOSED
 *                                 switch, 16 routes (only after the module is on)
 *   feature:install daily_tasks   its plan installs the daily prize first (its parent); 6 tables, 10 permissions, no menu
 *                                 row, 23 routes
 *   feature:remove daily_prize    refused while the daily tasks are installed (a dependent)
 *   feature:remove (both)         routes gone, switches closed, its menu rows and permissions taken away - every table and every data row still there
 *   feature:install (both) again  no migration, the same rows as the first install, nothing dropped, the menu back
 *
 * The shared test database is only read. The scratch database is dropped at the end.
 */
final class DailyPrizeInstallRemoveTest extends TestCase
{
    private const PRIZE = 'daily_prize';

    private const TASKS = 'daily_tasks';

    private const PRIZE_TABLES = ['daily_gifts', 'daily_gift_types', 'daily_gift_counts', 'daily_user_gifts'];

    private const TASK_TABLES = ['days', 'daily_tasks', 'user_day_progress', 'user_days_tasks_progress', 'task_rewards', 'user_task_rewards'];

    private const PRIZE_PERMISSIONS = [
        'browse-daily-prize', 'create-daily-prize', 'delete-daily-prize', 'edit-daily-prize', 'show-daily-prize',
        'browse-daily-gift', 'create-daily-gift', 'delete-daily-gift', 'edit-daily-gift', 'show-daily-gift',
    ];

    private const TASK_PERMISSIONS = [
        'browse-daily-task', 'create-daily-task', 'delete-daily-task', 'edit-daily-task', 'show-daily-task',
        'browse-daily-task-reward', 'create-daily-task-reward', 'delete-daily-task-reward', 'edit-daily-task-reward', 'show-daily-task-reward',
    ];

    private string $scratch;

    /** @var list<array<string,mixed>>|null the routes of the last boot, dropped when a command changes the server */
    private ?array $routeList = null;

    private string $dir;

    private string $source;

    protected function setUp(): void
    {
        parent::setUp();
        $this->source = (string) DB::connection()->getDatabaseName();
        $this->scratch = $this->source . '_dp';
        $this->dir = sys_get_temp_dir() . '/daily-prize-trial-' . bin2hex(random_bytes(4));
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

    private function migrationCount(string $module): int
    {
        return count(glob(base_path("Modules/{$module}/Database/Migrations/*.php")) ?: []);
    }

    private function migrationNames(): array
    {
        $names = [];
        foreach (['DailyPrize', 'Tasks'] as $m) {
            foreach (glob(base_path("Modules/{$m}/Database/Migrations/*.php")) ?: [] as $f) {
                $names[] = basename($f, '.php');
            }
        }

        return $names;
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
            if (in_array($table, array_merge(self::PRIZE_TABLES, self::TASK_TABLES), true)) {
                continue;
            }
            DB::statement("CREATE TABLE {$s}.`{$table}` LIKE {$src}.`{$table}`");
        }
        $in = "'" . implode("','", $this->migrationNames()) . "'";
        $perm = "'" . implode("','", array_merge(self::PRIZE_PERMISSIONS, self::TASK_PERMISSIONS)) . "'";
        foreach ([
            'migrations' => "migration NOT IN ({$in})",
            'admin_roles' => '1=1',
            'admin_permissions' => "slug NOT IN ({$perm})",
            'admin_menu' => "uri IS NULL OR uri NOT IN ('daily-gift-types','days')",
            'settings' => '1=1',
            'configs' => '1=1',
            'app_features' => "slug NOT IN ('" . self::PRIZE . "','" . self::TASKS . "')",
        ] as $table => $where) {
            DB::statement("INSERT INTO {$s}.`{$table}` SELECT * FROM {$src}.`{$table}` WHERE {$where}");
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        config(['database.connections.dp' => array_merge(config('database.connections.' . config('database.default')), ['database' => $this->scratch])]);
        DB::purge('dp');
        file_put_contents($this->dir . '/modules_statuses.json', json_encode(array_merge(
            json_decode((string) file_get_contents(base_path('modules_statuses.json')), true),
            ['DailyPrize' => false, 'Tasks' => false]
        )));
    }

    /** @return array{0:int,1:string} exit code and the output, against the scratch server */
    private function runArtisan(array $args): array
    {
        if (str_starts_with((string) ($args[0] ?? ''), 'feature:')) {
            $this->routeList = null;
        }
        $p = new Process(array_merge([PHP_BINARY, base_path('artisan')], $args), base_path(), [
            'DB_DATABASE' => $this->scratch,
            'APP_ENV' => 'testing',
            ...$this->childCacheEnv(),
            'MODULES_STATUSES_FILE' => $this->dir . '/modules_statuses.json',
        ], null, 300);
        $p->run();
        $out = preg_replace('/^.*DEPRECATED.*$/m', '', $p->getOutput() . $p->getErrorOutput());

        return [$p->getExitCode() ?? 1, (string) $out];
    }

    /** how many routes of the module this boot has (the controller's own namespace is the identity, not the uri) */
    private function routes(string $module): int
    {
        if ($this->routeList === null) {
            // one boot answers for both modules, and stays the answer until a command changes what is installed or open
            [$code, $out] = $this->runArtisan(['route:list', '--json']);
            $this->assertSame(0, $code, $out);
            $json = json_decode(substr($out, (int) strpos($out, '[')), true);
            $this->assertIsArray($json, 'route:list --json did not answer: ' . substr($out, 0, 300));
            $this->routeList = $json;
        }

        return count(array_filter($this->routeList, fn ($r) => str_contains((string) ($r['action'] ?? ''), 'Modules\\' . $module . '\\')));
    }

    private function footprint(): array
    {
        $c = DB::connection('dp');
        $all = array_merge(self::PRIZE_PERMISSIONS, self::TASK_PERMISSIONS);
        $ids = $c->table('admin_permissions')->whereIn('slug', $all)->pluck('id');

        return [
            'menu' => $c->table('admin_menu')->whereIn('uri', ['daily-gift-types', 'days'])->count(),
            'permissions' => $ids->count(),
            'permission_types' => $c->table('permission_types')->whereIn('permission_id', $ids)->count(),
            'records' => $c->table('feature_panel_rows')->whereIn('feature_slug', [self::PRIZE, self::TASKS])->count(),
            'ran' => $c->table('migrations')->whereIn('migration', $this->migrationNames())->count(),
            'switch_rows' => $c->table('app_features')->whereIn('slug', [self::PRIZE, self::TASKS])->count(),
        ];
    }

    /** @return array<string,bool> */
    private function tables(array $names): array
    {
        $out = [];
        foreach ($names as $t) {
            $out[$t] = DB::connection('dp')->getSchemaBuilder()->hasTable($t);
        }

        return $out;
    }

    private function on(string $module): bool
    {
        return (bool) (json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true)[$module] ?? false);
    }

    public function test_install_open_remove_and_install_again_on_an_empty_server(): void
    {
        $this->buildTheEmptyServer();
        $c = DB::connection('dp');
        $none = fn (array $t) => array_fill_keys($t, false);
        $all = fn (array $t) => array_fill_keys($t, true);

        // ---- the server really is empty of both features
        $this->assertSame($none(self::PRIZE_TABLES) + $none(self::TASK_TABLES), $this->tables(self::PRIZE_TABLES) + $this->tables(self::TASK_TABLES));
        $this->assertSame(['menu' => 0, 'permissions' => 0, 'permission_types' => 0, 'records' => 0, 'ran' => 0, 'switch_rows' => 0], $this->footprint());
        $this->assertSame(0, $this->routes('DailyPrize'), 'a switched-off module serves no route');
        $this->assertSame(0, $this->routes('Tasks'));

        // ---- the add-on's plan brings its parent along, and a plan writes nothing
        [$code, $out] = $this->runArtisan(['feature:install', self::TASKS]);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('install  daily_prize', $out, 'daily_tasks cannot go in without daily_prize: the plan installs it first');
        $this->assertSame($none(self::PRIZE_TABLES) + $none(self::TASK_TABLES), $this->tables(self::PRIZE_TABLES) + $this->tables(self::TASK_TABLES), 'a dry-run creates nothing');

        // ---- plan: reads, writes nothing
        [$code, $out] = $this->runArtisan(['feature:install', self::PRIZE]);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('will be created CLOSED', $out);
        $this->assertSame($none(self::PRIZE_TABLES), $this->tables(self::PRIZE_TABLES), 'a dry-run creates nothing');

        // ---- install the daily prize
        [$code, $out] = $this->runArtisan(['feature:install', self::PRIZE, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame($all(self::PRIZE_TABLES), $this->tables(self::PRIZE_TABLES));
        $this->assertSame($none(self::TASK_TABLES), $this->tables(self::TASK_TABLES), 'the add-on is not installed by it');
        $afterPrize = $this->footprint();
        $this->assertSame(['menu' => 1, 'permissions' => 10, 'permission_types' => 10, 'records' => 11, 'ran' => $this->migrationCount('DailyPrize'), 'switch_rows' => 1], $afterPrize);
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', self::PRIZE)->value('status'), 'installed CLOSED');
        $this->assertSame('Weekly Check-in', $c->table('admin_menu')->where('uri', 'daily-gift-types')->value('title'));
        $this->assertSame('browse-daily-prize', $c->table('admin_menu')->where('uri', 'daily-gift-types')->value('permission'));
        $this->assertSame(0, (int) $c->table('admin_menu')->where('uri', 'daily-gift-types')->value('parent_id'), 'a direct menu item: one page, no section, not the Users section');
        $this->assertTrue($this->on('DailyPrize'));
        $this->assertSame(16, $this->routes('DailyPrize'));

        // ---- install the add-on
        [$code, $out] = $this->runArtisan(['feature:install', self::TASKS, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame($all(self::TASK_TABLES), $this->tables(self::TASK_TABLES));
        $installed = $this->footprint();
        $this->assertSame(['menu' => 2, 'permissions' => 20, 'permission_types' => 20, 'records' => 23, 'ran' => $this->migrationCount('DailyPrize') + $this->migrationCount('Tasks'), 'switch_rows' => 2], $installed, 'the add-on plants its permissions, its one menu row and its section');
        $this->assertSame('Task Days', $c->table('admin_menu')->where('uri', 'days')->value('title'));
        $this->assertSame('browse-daily-task', $c->table('admin_menu')->where('uri', 'days')->value('permission'));
        $this->assertSame('Daily Tasks', $c->table('admin_menu')->where('id', $c->table('admin_menu')->where('uri', 'days')->value('parent_id'))->value('title'), 'its own Daily Tasks section, not the one of the check-in');
        $this->assertSame(23, $this->routes('Tasks'));

        // ---- open, use: a streak row and a day (a user holds the FK)
        foreach ([self::PRIZE, self::TASKS] as $slug) {
            [$code, $out] = $this->runArtisan(['feature:open', $slug]);
            $this->assertSame(0, $code, $out);
        }
        $user = (int) $c->table('users')->insertGetId(['coin_balance' => 123456789012]);
        $c->table('daily_gift_counts')->insert(['user_id' => $user, 'day_count' => 3]);
        $day = (int) $c->table('days')->insertGetId(['title' => 'd1', 'day_number' => 1]);
        $rows = ['users.coin_balance' => (string) $c->table('users')->sum('coin_balance'), 'streaks' => $c->table('daily_gift_counts')->count(), 'days' => $c->table('days')->count()];

        // ---- the feature cannot be removed under its add-on
        [$code, $out] = $this->runArtisan(['feature:remove', self::PRIZE, '--apply', '--force']);
        $this->assertNotSame(0, $code, 'daily_tasks depends on daily_prize: ' . $out);
        $this->assertTrue($this->on('DailyPrize'), 'a refused remove switches nothing off');

        // ---- remove the add-on ALONE: the daily prize is untouched
        [$code, $out] = $this->runArtisan(['feature:remove', self::TASKS, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertFalse($this->on('Tasks'));
        $this->assertTrue($this->on('DailyPrize'), 'removing the add-on leaves the feature installed');
        $this->assertSame(0, $this->routes('Tasks'), 'the add-on routes are gone');
        $this->assertSame(16, $this->routes('DailyPrize'), 'and the daily prize still serves its 16');
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', self::TASKS)->value('status'));
        $this->assertSame(1, (int) $c->table('app_features')->where('slug', self::PRIZE)->value('status'), 'the daily prize switch is still open');

        // ---- remove the feature: its panel rows go, its tables and data stay
        [$code, $out] = $this->runArtisan(['feature:remove', self::PRIZE, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame($all(self::PRIZE_TABLES) + $all(self::TASK_TABLES), $this->tables(self::PRIZE_TABLES) + $this->tables(self::TASK_TABLES), 'the tables survive');
        $this->assertSame($rows, ['users.coin_balance' => (string) $c->table('users')->sum('coin_balance'), 'streaks' => $c->table('daily_gift_counts')->count(), 'days' => $c->table('days')->count()], 'and so does every row');
        $this->assertSame(['menu' => 0, 'permissions' => 0, 'permission_types' => 0, 'records' => 0, 'ran' => $installed['ran'], 'switch_rows' => $installed['switch_rows']], $this->footprint(), 'the remove takes its own menu rows, permissions and their records away; the migrations stay Ran and the switch rows stay');
        $this->assertFalse($this->on('DailyPrize'));
        $this->assertFalse($this->on('Tasks'));
        foreach ([self::PRIZE, self::TASKS] as $slug) {
            $this->assertSame(0, (int) $c->table('app_features')->where('slug', $slug)->value('status'), "{$slug}: the switch is closed");
        }
        $this->assertSame(0, $this->routes('DailyPrize'), 'the routes are gone on the next boot');
        $this->assertSame(0, $this->routes('Tasks'));
        $this->assertSame(0, $this->hiddenMenuRows(true), 'control (module on): nothing hidden');
        $this->assertSame(0, $this->hiddenMenuRows(false), 'no menu row of the two is left to show');

        // ---- install again: no migration, nothing new, nothing dropped
        foreach ([self::PRIZE, self::TASKS] as $slug) {
            [$code, $out] = $this->runArtisan(['feature:install', $slug]);
            $this->assertSame(0, $code, $out);
            $this->assertSame(0, substr_count($out, 'migrate '), "{$slug}: nothing is pending: " . $out);
            [$code, $out] = $this->runArtisan(['feature:install', $slug, '--apply', '--force']);
            $this->assertSame(0, $code, $out);
        }
        $this->assertSame($installed, $this->footprint(), 'a second install brings back exactly the rows the first one planted');
        $this->assertSame($rows, ['users.coin_balance' => (string) $c->table('users')->sum('coin_balance'), 'streaks' => $c->table('daily_gift_counts')->count(), 'days' => $c->table('days')->count()], 'and drops nothing');
        $this->assertSame(2, $this->hiddenMenuRows(true), 'a reinstall leaves the switches CLOSED, as a first install does: the two rows stay hidden');
        foreach ([self::PRIZE, self::TASKS] as $slug) {
            [$code, $out] = $this->runArtisan(['feature:open', $slug]);
            $this->assertSame(0, $code, $out);
        }
        $this->assertSame(0, $this->hiddenMenuRows(true), 'the menu is visible again once the switches are open');
        $this->assertSame(16, $this->routes('DailyPrize'));
        $this->assertSame(23, $this->routes('Tasks'));
        [$code, $out] = $this->runArtisan(['migrate', '--pretend', '--force']);
        $this->assertStringContainsString('Nothing to migrate', $out, 'no migration is pending on the server that went through the whole trial');
    }

    private function hiddenMenuRows(bool $moduleOn): int
    {
        $file = $this->dir . '/gate-statuses.json';
        file_put_contents($file, json_encode(array_merge(json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true), ['DailyPrize' => $moduleOn, 'Tasks' => $moduleOn])));
        $default = DB::getDefaultConnection();
        DB::setDefaultConnection('dp');
        try {
            // the switches were changed by other processes (the artisan commands): this process's memo of them is stale
            \App\Support\FeatureSwitch::flush();
            \App\Services\AppFeatureService::forgetStatus(self::PRIZE);
            \App\Services\AppFeatureService::forgetStatus(self::TASKS);
            PanelMenuGate::useDefault(null);
            $gate = new PanelMenuGate(base_path('Modules'), $file);
            $rows = DB::connection('dp')->table('admin_menu')->whereIn('uri', ['daily-gift-types', 'days'])->get();

            return $rows->filter(fn ($r) => $gate->hides((array) $r))->count();
        } finally {
            DB::setDefaultConnection($default);
            PanelMenuGate::useDefault(null);
        }
    }
}
