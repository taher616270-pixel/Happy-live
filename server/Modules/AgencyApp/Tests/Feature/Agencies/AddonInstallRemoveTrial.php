<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Agencies;

use App\Features\PanelMenuGate;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Tests\Support\SandboxedArtisan;
use Tests\TestCase;

/**
 * An add-on of agencies through the REAL commands on an empty server (the shape of HostLevelInstallRemoveTest, for any add-on).
 *
 * A scratch database is cloned from the test database's structure (every base table, none of the add-on's own tables, none of
 * its migrations, panel rows or switch), the real artisan commands run against it with the module switched off in a throw-away
 * modules_statuses.json (the parent agencies stays ON), and every promise of "one command installs it, one command removes it"
 * is read back from that database and from the router of a fresh boot. The expected numbers come from the add-on's own
 * feature.json, so a permission or menu row added there is counted without touching this file.
 *
 * The shared test database is only read. The scratch database is dropped at the end.
 *
 * Every command runs through SandboxedArtisan: public_path() of the child is a folder of the trial's own, so the files the add-on
 * publishes and removes are never the checkout's (a run cut at the time limit between 'remove' and 'install again' used to leave
 * public/ without them). tearDown checks it: what the checkout's public/ held when the trial started is still there.
 *
 * What a command costs. feature:install and feature:remove hash every module of the checkout before they plan (SandboxedArtisan only
 * shares that between commands it runs in one process), and an install plans and applies the add-on's whole closure (the features it
 * requires, each of them again). On a loaded machine one install is 60 to 80 s, so the whole lifecycle does not fit the 180 s of one
 * heavy.sh run. Two things keep it short: a read of a boot (the routes) shares its process with the command that comes next when that
 * command does not change what a boot loads, and an add-on whose lifecycle still does not fit names one half per class (stages()):
 * the 'remove' half starts from a server the installer's own apply() installed the add-on on, for the add-on alone.
 */
abstract class AddonInstallRemoveTrial extends TestCase
{
    abstract protected function slug(): string;

    abstract protected function module(): string;

    /** @return list<string> */
    abstract protected function tables(): array;

    /**
     * The halves of the lifecycle this class runs, in this order: 'install' (an empty server: plan, install, open) and 'remove' (an
     * installed server: remove, install again). Both is the whole trial and is the default. A class that names one half is the add-on's
     * other half's partner: together they are the lifecycle, and each fits one run.
     *
     * @return list<string>
     */
    protected function stages(): array
    {
        return ['install', 'remove'];
    }

    /** installs the add-on alone, through the installer's apply(): its migrations, its rows, its switch, its files (no plan, no closure) and opens it, as the 'remove' half starts from an installed, open add-on */
    private const INSTALL_ONLY = <<<'PHP'
$slug = (string) getenv('TRIAL_SLUG');
$module = (string) getenv('TRIAL_MODULE');
$modules = base_path('Modules');
$manifest = json_decode((string) file_get_contents($modules . '/' . $module . '/feature.json'), true);
$migrations = array_map(fn ($file) => basename($file, '.php'), glob($modules . '/' . $module . '/Database/Migrations/*.php') ?: []);
sort($migrations, SORT_STRING);
(new App\Features\FeatureInstaller($modules, (string) getenv('MODULES_STATUSES_FILE')))->apply([
    'slug' => $slug,
    'order' => [$slug],
    'errors' => [],
    'steps' => [$slug => [
        'components' => [],
        'module' => $module,
        'app_switch' => is_string($manifest['app_switch'] ?? null) ? $manifest['app_switch'] : $slug,
        'installed' => false,
        'migrations' => $migrations,
        'destructive' => [],
        'violations' => [],
    ]],
]);
$exit = Illuminate\Support\Facades\Artisan::call('feature:open', ['slugs' => [$slug]]);
echo 'open exit ', $exit, "\n", Illuminate\Support\Facades\Artisan::output();
exit($exit);
PHP;

    private string $scratch;

    private string $dir;

    private SandboxedArtisan $artisan;

    /** @var array{assets: array<string, ?string>, files: list<string>} */
    private array $realPublic;

    private string $source;

    private array $manifest;

    protected function setUp(): void
    {
        parent::setUp();
        $this->source = (string) DB::connection()->getDatabaseName();
        // one scratch database per class and per half, so the two halves of an add-on may run at the same time
        $this->scratch = $this->source . '_' . substr($this->slug(), 0, 4) . 'ad' . (count($this->stages()) === 1 ? substr($this->stages()[0], 0, 1) : '');
        $this->dir = sys_get_temp_dir() . '/addon-trial-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0777, true);
        $this->artisan = new SandboxedArtisan($this->dir);
        $this->manifest = json_decode((string) file_get_contents(base_path('Modules/' . $this->module() . '/feature.json')), true);
        $this->realPublic = SandboxedArtisan::fingerprintOfRealPublic(base_path('Modules/' . $this->module()));
    }

    protected function tearDown(): void
    {
        DB::statement('DROP DATABASE IF EXISTS `' . $this->scratch . '`');
        $this->artisan->clean();
        try {
            // whatever happened above (a failed step, a child cut short), the checkout's public/ is as the trial found it
            $now = SandboxedArtisan::fingerprintOfRealPublic(base_path('Modules/' . $this->module()));
            $this->assertSame($this->realPublic['assets'], $now['assets'], "the add-on's files in the real public/ are as the trial found them");
            $this->assertSame([], array_values(array_diff($this->realPublic['files'], $now['files'])), 'no file of the real public/ is gone');
        } finally {
            parent::tearDown();
        }
    }

    /** @return string[] */
    private function migrationNames(): array
    {
        return array_map(fn ($f) => basename($f, '.php'), glob(base_path('Modules/' . $this->module() . '/Database/Migrations/*.php')) ?: []);
    }

    /** @return string[] */
    private function permissions(): array
    {
        return array_column($this->manifest['slots']['panel_permissions'] ?? [], 'key');
    }

    /** @return string[] */
    private function leaves(): array
    {
        $out = [];
        foreach ($this->manifest['slots']['panel_menu'] ?? [] as $section) {
            foreach ($section['children'] ?? [] as $child) {
                $out[] = $child['uri'];
            }
        }

        return $out;
    }

    /** sections the add-on creates itself (a section of the base, such as Agencies, is not its own) */
    private function ownSections(): array
    {
        $own = [];
        foreach ($this->manifest['slots']['panel_menu'] ?? [] as $section) {
            if (! in_array($section['title'], ['Agencies', 'Regions & Countries'], true)) {
                $own[] = $section['title'];
            }
        }

        return $own;
    }

    private function typeCount(): int
    {
        return array_sum(array_map(fn ($p) => count($p['default_positions'] ?? []), $this->manifest['slots']['panel_permissions'] ?? []));
    }

    private function sqlList(array $items): string
    {
        return $items === [] ? "''" : "'" . implode("','", array_map('addslashes', $items)) . "'";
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
            if (in_array($table, $this->tables(), true)) {
                continue;
            }
            DB::statement("CREATE TABLE {$s}.`{$table}` LIKE {$src}.`{$table}`");
        }
        $menuWhere = '1=1';
        if ($this->leaves() !== []) {
            $menuWhere = 'uri NOT IN (' . $this->sqlList($this->leaves()) . ') OR uri IS NULL';
        }
        if ($this->ownSections() !== []) {
            $menuWhere = '(' . $menuWhere . ') AND NOT (uri IS NULL AND parent_id = 0 AND title IN (' . $this->sqlList($this->ownSections()) . '))';
        }
        foreach ([
            'migrations' => 'migration NOT IN (' . $this->sqlList($this->migrationNames()) . ')',
            'admin_roles' => '1=1',
            'admin_permissions' => 'slug NOT IN (' . $this->sqlList($this->permissions()) . ')',
            'admin_menu' => $menuWhere,
            'settings' => '1=1',
            'configs' => '1=1',
            'app_features' => "slug <> '" . $this->slug() . "'",
        ] as $table => $where) {
            DB::statement("INSERT INTO {$s}.`{$table}` SELECT * FROM {$src}.`{$table}` WHERE {$where}");
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        config(['database.connections.adn' => array_merge(config('database.connections.' . config('database.default')), ['database' => $this->scratch])]);
        DB::purge('adn');
        file_put_contents($this->dir . '/modules_statuses.json', json_encode(array_merge(
            json_decode((string) file_get_contents((string) (getenv('MODULES_STATUSES_FILE') ?: base_path('modules_statuses.json'))), true),   // a suite scratch install carries only the modules it installed
            [$this->module() => false]
        )));
    }

    /** the environment of every command of the trial: the scratch database, the throw-away modules_statuses.json */
    private function env(): array
    {
        return [
            'DB_DATABASE' => $this->scratch,
            'APP_ENV' => 'testing',
            ...$this->childCacheEnv(),
            'MODULES_STATUSES_FILE' => $this->dir . '/modules_statuses.json',
            'CACHE_DRIVER' => 'file',
            'CACHE_STORE' => 'file',
        ];
    }

    /** @return array{0:int,1:string} */
    private function runArtisan(array $args): array
    {
        [$code, $out] = $this->artisan->run($args, $this->env());

        return [$code, (string) preg_replace('/^.*DEPRECATED.*$/m', '', $out)];
    }

    /**
     * @param  list<list<string>>  $commands  see SandboxedArtisan::runMany(): one process, the commands in order
     * @return list<array{0:int,1:string}>
     */
    private function runMany(array $commands): array
    {
        return array_map(
            fn (array $result): array => [$result[0], (string) preg_replace('/^.*DEPRECATED.*$/m', '', $result[1])],
            $this->artisan->runMany($commands, $this->env()),
        );
    }

    /** the number of the add-on's routes in the answer of route:list --json (a boot of the process that answered) */
    private function routeCount(string $answer): int
    {
        $json = json_decode(substr($answer, (int) strpos($answer, '[')), true);
        $this->assertIsArray($json, 'route:list --json did not answer: ' . substr($answer, 0, 300));
        $prefix = 'Modules\\' . $this->module() . '\\Http\\Controllers\\';

        return count(array_filter($json, fn ($r) => str_contains((string) ($r['action'] ?? ''), $prefix)));
    }

    /** the add-on's routes on a boot of a fresh process */
    private function routes(): int
    {
        [$code, $out] = $this->runArtisan(['route:list', '--json']);
        $this->assertSame(0, $code, $out);

        return $this->routeCount($out);
    }

    private function footprint(): array
    {
        $c = DB::connection('adn');
        $ids = $c->table('admin_permissions')->whereIn('slug', $this->permissions())->pluck('id');

        return [
            'menu' => $c->table('admin_menu')->whereIn('uri', $this->leaves())->count()
                + ($this->ownSections() === [] ? 0 : $c->table('admin_menu')->where('parent_id', 0)->whereNull('uri')->whereIn('title', $this->ownSections())->count()),
            'permissions' => $ids->count(),
            'permission_types' => $c->table('permission_types')->whereIn('permission_id', $ids)->count(),
            'records' => $c->table('feature_panel_rows')->where('feature_slug', $this->slug())->count(),
            'ran' => $c->table('migrations')->whereIn('migration', $this->migrationNames())->count(),
            'switch_rows' => $c->table('app_features')->where('slug', $this->slug())->count(),
        ];
    }

    /** @return array<string, string> final table name => the name its migration creates (a table a later base migration renamed) */
    protected function createdAs(): array
    {
        return [];
    }

    private function tableState(): array
    {
        $out = [];
        $schema = DB::connection('adn')->getSchemaBuilder();
        foreach ($this->tables() as $t) {
            $out[$t] = $schema->hasTable($t) || $schema->hasTable($this->createdAs()[$t] ?? $t);
        }

        return $out;
    }

    private function emptyFootprint(): array
    {
        return ['menu' => 0, 'permissions' => 0, 'permission_types' => 0, 'records' => 0, 'ran' => 0, 'switch_rows' => 0];
    }

    /** the server really is empty of the add-on: none of its tables, rows, migrations or switch */
    private function assertTheServerIsEmpty(): void
    {
        $this->assertSame(array_fill_keys($this->tables(), false), $this->tableState());
        $this->assertSame($this->emptyFootprint(), $this->footprint());
    }

    /**
     * What an install leaves, read from the database: the tables, the menu rows, the permissions with their types, each recorded as the add-on's
     * own, its migrations, the switch row (closed, 0, as the install makes it; 1 once it is opened) and the module on in the statuses file.
     *
     * @return array<string, int> the footprint
     */
    private function assertWhatAnInstallLeft(int $switch = 0): array
    {
        $menu = count($this->leaves()) + count($this->ownSections());
        $this->assertSame(array_fill_keys($this->tables(), true), $this->tableState(), 'every table of the add-on exists');
        $installed = $this->footprint();
        $this->assertSame($menu, $installed['menu'], 'the menu rows the command planted');
        $this->assertSame(count($this->permissions()), $installed['permissions'], 'the permissions');
        $this->assertSame($this->typeCount(), $installed['permission_types'], 'and their types');
        $this->assertSame(count($this->permissions()) + $menu, $installed['records'], 'each one recorded as the add-on\'s own');
        $this->assertSame(count($this->migrationNames()), $installed['ran']);
        $this->assertSame(1, $installed['switch_rows']);
        $this->assertSame($switch, (int) DB::connection('adn')->table('app_features')->where('slug', $this->slug())->value('status'), $switch === 0 ? 'installed CLOSED' : 'installed and open');
        $this->assertTrue(json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true)[$this->module()]);

        return $installed;
    }

    public function test_install_open_remove_and_install_again_on_an_empty_server(): void
    {
        $stages = $this->stages();
        $this->assertNotSame([], $stages);
        $this->assertSame([], array_values(array_diff($stages, ['install', 'remove'])), 'stages() names install and/or remove');

        $this->buildTheEmptyServer();
        $this->assertTheServerIsEmpty();

        $installed = null;
        $after = null;
        if (in_array('install', $stages, true)) {
            [$installed, $after] = $this->installStage();
        } else {
            $installed = $this->installTheAddOnAlone();
        }
        if (in_array('remove', $stages, true)) {
            $this->removeStage($installed, $after);
        }
    }

    /**
     * The empty server, a dry-run, the install and the opening, each through the real command.
     *
     * @return array{0: array<string, int>, 1: int} the footprint the install left and the routes of a boot with the add-on on
     */
    private function installStage(): array
    {
        $slug = $this->slug();
        $c = DB::connection('adn');

        // ---- plan: reads, writes nothing (one process: the routes of a boot with the module off, then the dry-run)
        [[$code, $routes], [$planCode, $out]] = $this->runMany([['route:list', '--json'], ['feature:install', $slug]]);
        $this->assertSame(0, $code, $routes);
        $this->assertSame(0, $this->routeCount($routes), 'a switched-off module serves none of its routes');
        $this->assertSame(0, $planCode, $out);
        $this->assertStringContainsString('will be created CLOSED', $out);
        $this->assertSame(array_fill_keys($this->tables(), false), $this->tableState(), 'a dry-run creates nothing');
        $this->assertSame($this->emptyFootprint(), $this->footprint(), 'and plants no row');

        // ---- install
        [$code, $out] = $this->runArtisan(['feature:install', $slug, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $installed = $this->assertWhatAnInstallLeft();

        // ---- open (one process: the routes of a boot with the add-on on, then the switch)
        [[$code, $routes], [$openCode, $out]] = $this->runMany([['route:list', '--json'], ['feature:open', $slug]]);
        $this->assertSame(0, $code, $routes);
        $after = $this->routeCount($routes);
        $this->assertGreaterThan(0, $after, 'the routes exist on the next boot');
        $this->assertSame(0, $openCode, $out);
        $this->assertSame(1, (int) $c->table('app_features')->where('slug', $slug)->value('status'));

        return [$installed, $after];
    }

    /**
     * An installed, open add-on without the plan and the closure of the command: the installer's own apply() for the add-on alone (what
     * the install stage proves for the command), then feature:open. What it leaves is read back as after an install.
     *
     * @return array<string, int> the footprint
     */
    private function installTheAddOnAlone(): array
    {
        // what a real install has switched on by now: the add-on's closure (the registry drops a feature whose requirement is not enabled)
        $statuses = json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true);
        foreach ($this->closureModules() as $module) {
            $statuses[$module] = true;
        }
        file_put_contents($this->dir . '/modules_statuses.json', json_encode($statuses));

        $process = $this->artisan->script('install-only.php', self::INSTALL_ONLY, $this->env() + ['TRIAL_SLUG' => $this->slug(), 'TRIAL_MODULE' => $this->module()]);
        $process->run();
        $this->assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());

        return $this->assertWhatAnInstallLeft(1);
    }

    /**
     * The module folders of the features the add-on requires, and of what those require, and of the parent an add-on names (the installer's
     * hard dependencies, transitively): not the add-on's own folder.
     *
     * @return list<string>
     */
    private function closureModules(): array
    {
        $bySlug = [];
        foreach (glob(base_path('Modules/*/feature.json')) ?: [] as $file) {
            $m = json_decode((string) file_get_contents($file), true);
            if (is_array($m) && is_string($m['slug'] ?? null)) {
                $bySlug[$m['slug']] = ['dir' => basename(dirname($file)), 'manifest' => $m];
            }
        }
        $seen = [];
        $visit = function (string $slug) use (&$visit, &$seen, $bySlug): void {
            if (isset($seen[$slug]) || ! isset($bySlug[$slug])) {
                return;
            }
            $seen[$slug] = $bySlug[$slug]['dir'];
            $m = $bySlug[$slug]['manifest'];
            foreach ((array) ($m['requires'] ?? []) as $required) {
                if (is_string($required) && ! str_starts_with($required, 'base:')) {
                    $visit(explode('@', $required, 2)[0]);
                }
            }
            if (($m['kind'] ?? null) === 'addon' && is_string($m['parent'] ?? null)) {
                $visit($m['parent']);
            }
        };
        $visit($this->slug());

        return array_values(array_diff($seen, [$this->module()]));
    }

    /**
     * The remove and the install again, each through the real command, from an installed, open add-on.
     *
     * @param  array<string, int>  $installed  the footprint the install left
     * @param  int|null  $after  the routes of a boot with the add-on on, when the install stage read them
     */
    private function removeStage(array $installed, ?int $after): void
    {
        $slug = $this->slug();
        $c = DB::connection('adn');
        $menu = count($this->leaves()) + count($this->ownSections());

        // ---- use: a user row stays through the remove
        $c->table('users')->insertGetId(['coin_balance' => 123456789012, 'diamond_balance' => 987654321]);
        $rows = (string) $c->table('users')->sum('coin_balance');

        // ---- remove: detaches, deletes nothing (a half that starts here has not read the routes: one process, the routes first, then the remove)
        $commands = [['feature:remove', $slug, '--apply', '--force']];
        if ($after === null) {
            array_unshift($commands, ['route:list', '--json']);
        }
        $results = $this->runMany($commands);
        [$code, $out] = array_pop($results);
        if ($after === null) {
            [$routesCode, $routes] = $results[0];
            $this->assertSame(0, $routesCode, $routes);
            $after = $this->routeCount($routes);
            $this->assertGreaterThan(0, $after, 'the routes exist on a boot with the add-on on');
        }
        $this->assertSame(0, $code, $out);
        $this->assertSame(array_fill_keys($this->tables(), true), $this->tableState(), 'the tables survive');
        $this->assertSame($rows, (string) $c->table('users')->sum('coin_balance'), 'and so does every row');
        // the removal takes down the panel the add-on planted (the base, 2026-11-05: feature:remove deletes its menu rows with their role links, its
        // permissions with their types and grants, and the ownership records of both); the migration records and the switch row stay, and a reinstall plants the panel again
        $this->assertSame(array_merge($installed, ['menu' => 0, 'permissions' => 0, 'permission_types' => 0, 'records' => 0]), $this->footprint(), 'the planted panel is gone; the migration records and the switch row stay');
        $this->assertFalse(json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true)[$this->module()]);
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', $slug)->value('status'), 'the switch is closed');
        $this->assertSame(0, $this->hiddenMenuRows(true), 'control (module on): nothing hidden');
        $this->assertSame(0, $this->hiddenMenuRows(false), 'no row of the add-on is left to hide: the removal deleted the menu it planted');

        // ---- install again: the routes of a fresh boot after the remove, then the install (one process); the plan it prints says no migration is pending
        [[$routesCode, $routes], [$code, $out]] = $this->runMany([['route:list', '--json'], ['feature:install', $slug, '--apply', '--force']]);
        $this->assertSame(0, $routesCode, $routes);
        $this->assertSame(0, $this->routeCount($routes), 'every route of the add-on is gone on the next boot');
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('0 pending migration(s)', $out);
        $this->assertSame($installed, $this->footprint(), 'a second install adds no row anywhere');
        $this->assertSame($rows, (string) $c->table('users')->sum('coin_balance'), 'and drops nothing');
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', $slug)->value('status'), 'still closed: opening is the owner\'s step');
        // planted again and recorded as the add-on's own, the rows follow the gate: a feature whose switch is closed has no rows in the sidebar (PanelMenuGate), and the
        // install leaves the switch closed (opening is the owner's step), so they are hidden until it is opened
        $this->assertSame($menu, $this->hiddenMenuRows(true), 'the menu rows are planted again and hidden while the switch is closed');
        $this->assertSame($after, $this->routes());
    }

    private function hiddenMenuRows(bool $moduleOn): int
    {
        $file = $this->dir . '/gate-statuses.json';
        file_put_contents($file, json_encode(array_merge(json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true), [$this->module() => $moduleOn])));
        $default = DB::getDefaultConnection();
        DB::setDefaultConnection('adn');
        try {
            PanelMenuGate::useDefault(null);
            $gate = new PanelMenuGate(base_path('Modules'), $file);
            $q = DB::connection('adn')->table('admin_menu')->where(function ($w) {
                $w->whereIn('uri', $this->leaves());
                if ($this->ownSections() !== []) {
                    $w->orWhere(fn ($x) => $x->where('parent_id', 0)->whereNull('uri')->whereIn('title', $this->ownSections()));
                }
            });

            return $q->get()->filter(fn ($r) => $gate->hides((array) $r))->count();
        } finally {
            DB::setDefaultConnection($default);
            PanelMenuGate::useDefault(null);
        }
    }
}
