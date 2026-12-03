<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature;

use App\Features\PanelMenuGate;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Banners and splash through the REAL commands on an empty server (the invitation's I3 trial, for this feature).
 *
 * A scratch database is cloned from the test database's structure (every base table, none of the 6 banner tables, no row of
 * the feature's panel), the real artisan commands run against it with the module switched off in a throw-away
 * modules_statuses.json, and the promise "one command installs it, one command removes it, absence is as if nothing was
 * there" is read back from that database and from the router of a fresh boot:
 *
 *   feature:install   the 6 tables, the migrations as Ran, the 3 menu pages, the 18 permissions, a CLOSED switch, the routes
 *   feature:remove    the module off, the routes gone, the switch closed, the panel rows and permissions it planted gone -
 *                     every table and data row, and the migration records, still there
 *   feature:install   again: no migration, the same panel rows planted again, nothing dropped, the pages back
 *
 * The shared test database is only read. The scratch database is dropped at the end.
 */
final class BannersInstallRemoveTest extends TestCase
{
    private const SLUG = 'banners_splash';

    private const MODULE = 'Banners';

    private const TABLES = ['banners', 'user_banner_shows', 'home_carousels', 'home_carousel_displays', 'banner_country', 'superadmin_banner_requests'];

    private const LEAVES = ['home_carousels', 'home-carousel-settings', 'banners', 'country-banner-requests'];

    /** one URL of each family, so "18 routes" cannot pass with 18 wrong ones */
    private const MUST_EXIST = ['api/banners', 'api/home_carousels', 'admin/banners', 'admin/home_carousels', 'admin/country-banner-requests'];

    private string $scratch;

    private string $dir;

    private string $source;

    /** @var list<string> */
    private array $permissions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->source = (string) DB::connection()->getDatabaseName();
        $this->scratch = $this->source . '_b3';
        $this->dir = sys_get_temp_dir() . '/banners-trial-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0777, true);
        $manifest = json_decode((string) file_get_contents(base_path('Modules/Banners/feature.json')), true);
        $this->permissions = array_column($manifest['slots']['panel_permissions'], 'key');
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

    /** the base as a server that never had the feature: structure of everything, rows of the few tables the commands read */
    private function buildTheEmptyServer(): void
    {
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
        $mine = array_map(fn ($f) => basename($f, '.php'), glob(base_path('Modules/Banners/Database/Migrations/*.php')) ?: []);
        $in = "'" . implode("','", $mine) . "'";
        $perm = "'" . implode("','", $this->permissions) . "'";
        $leaves = "'" . implode("','", self::LEAVES) . "'";
        foreach ([
            'migrations' => "migration NOT IN ({$in})",
            'admin_roles' => '1=1',
            'admin_permissions' => "slug NOT IN ({$perm})",
            // the base has no "Banners & Splash" section: the feature plants it with its menu
            'admin_menu' => "(uri IS NULL AND title <> 'Banners & Splash') OR uri NOT IN ({$leaves})",
            'settings' => '1=1',
            'configs' => '1=1',
            'app_features' => "slug <> '" . self::SLUG . "'",
        ] as $table => $where) {
            DB::statement("INSERT INTO {$s}.`{$table}` SELECT * FROM {$src}.`{$table}` WHERE {$where}");
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        config(['database.connections.b3' => array_merge(config('database.connections.' . config('database.default')), ['database' => $this->scratch])]);
        DB::purge('b3');
        // the trial server is an empty one: a feature of this checkout that cannot work without this one is not on it either
        $off = [self::MODULE => false];
        foreach (glob(base_path('Modules/*/feature.json')) ?: [] as $manifestFile) {
            $other = json_decode((string) file_get_contents($manifestFile), true);
            if (in_array(self::SLUG, array_map(fn ($r) => explode('@', (string) $r)[0], $other['requires'] ?? []), true)) {
                $off[basename(dirname($manifestFile))] = false;
            }
        }
        file_put_contents($this->dir . '/modules_statuses.json', json_encode(array_merge(
            json_decode((string) file_get_contents(base_path('modules_statuses.json')), true),
            $off
        )));
    }

    /** @return array{0:int,1:string} exit code and the output, against the scratch server */
    private function runArtisan(array $args): array
    {
        $p = new Process(array_merge([PHP_BINARY, base_path('artisan')], $args), base_path(), [
            'DB_DATABASE' => $this->scratch,
            'APP_ENV' => 'testing',
            ...$this->childCacheEnv(),
            'MODULES_STATUSES_FILE' => $this->dir . '/modules_statuses.json',
        ], null, 600);
        $p->run();
        $out = preg_replace('/^.*DEPRECATED.*$/m', '', $p->getOutput() . $p->getErrorOutput());

        return [$p->getExitCode() ?? 1, (string) $out];
    }

    /** @return list<string> the uris this boot serves for the module's controllers, sorted */
    private function routes(): array
    {
        [$code, $out] = $this->runArtisan(['route:list', '--json']);
        $this->assertSame(0, $code, $out);
        $json = json_decode(substr($out, (int) strpos($out, '[')), true);
        $this->assertIsArray($json, 'route:list --json did not answer: ' . substr($out, 0, 300));

        $uris = [];
        foreach ($json as $r) {
            if (str_contains((string) ($r['action'] ?? ''), 'Modules\\Banners\\')) {
                $uris[] = ltrim((string) $r['uri'], '/') . ' ' . $r['method'];
            }
        }
        sort($uris);

        return $uris;
    }

    /** @return array<string, string> uri => action, of the two URLs the app calls at launch and on the home pages */
    private function appUrls(): array
    {
        [$code, $out] = $this->runArtisan(['route:list', '--json']);
        $this->assertSame(0, $code, $out);
        $json = json_decode(substr($out, (int) strpos($out, '[')), true);
        $found = [];
        foreach ($json as $r) {
            $uri = ltrim((string) $r['uri'], '/');
            if (in_array($uri, ['api/banners', 'api/home_carousels'], true)) {
                $found[$uri] = (string) $r['action'];
            }
        }
        ksort($found);

        return $found;
    }

    private function assertTheRoutesAreThere(array $uris): void
    {
        foreach (self::MUST_EXIST as $needle) {
            $this->assertNotEmpty(array_filter($uris, fn ($u) => str_starts_with($u, $needle . ' ') || str_starts_with($u, $needle . '/')), "no route for {$needle}");
        }
    }

    /** the numbers that must not move when the feature is installed a second time */
    private function footprint(): array
    {
        $c = DB::connection('b3');
        $perms = $c->table('admin_permissions')->whereIn('slug', $this->permissions);

        return [
            'menu' => $c->table('admin_menu')->whereIn('uri', self::LEAVES)->count(),
            'section' => $c->table('admin_menu')->where('title', 'Banners & Splash')->whereNull('uri')->count(),
            'permissions' => (clone $perms)->count(),
            'permission_types' => $c->table('permission_types')->whereIn('permission_id', (clone $perms)->pluck('id'))->count(),
            'records' => $c->table('feature_panel_rows')->where('feature_slug', self::SLUG)->count(),
            'ran' => $c->table('migrations')->whereIn('migration', array_map(fn ($f) => basename($f, '.php'), glob(base_path('Modules/Banners/Database/Migrations/*.php')) ?: []))->count(),
            'switch_rows' => $c->table('app_features')->where('slug', self::SLUG)->count(),
        ];
    }

    private function tables(): array
    {
        $out = [];
        foreach (self::TABLES as $t) {
            $out[$t] = DB::connection('b3')->getSchemaBuilder()->hasTable($t);
        }

        return $out;
    }

    public function test_install_open_remove_and_install_again_on_an_empty_server(): void
    {
        $this->buildTheEmptyServer();
        $c = DB::connection('b3');
        $none = array_fill_keys(self::TABLES, false);
        $all = array_fill_keys(self::TABLES, true);
        $migrations = count(glob(base_path('Modules/Banners/Database/Migrations/*.php')) ?: []);

        // ---- the server really is empty of the feature
        $this->assertSame($none, $this->tables());
        $empty = $this->footprint();
        $this->assertSame(['menu' => 0, 'section' => 0, 'permissions' => 0, 'permission_types' => 0, 'records' => 0, 'ran' => 0, 'switch_rows' => 0], $empty);
        $this->assertSame([], $this->routes(), 'a switched-off module serves none of its routes');
        $this->assertSame([], $this->appUrls(), 'a base without the feature serves neither banner URL');

        // ---- plan: reads, writes nothing
        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG]);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('will be created CLOSED', $out);
        $this->assertSame($migrations, substr_count($out, 'migrate '), 'every migration of the module is listed: ' . $out);
        $this->assertSame($none, $this->tables(), 'a dry-run creates nothing');

        // ---- install
        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame($all, $this->tables(), 'the six tables exist');
        $installed = $this->footprint();
        $this->assertSame(4, $installed['menu'], 'the four pages');
        $this->assertSame(1, $installed['section'], 'the feature plants its own section');
        $this->assertSame(count($this->permissions), $installed['permissions']);
        $declared = json_decode((string) file_get_contents(base_path('Modules/Banners/feature.json')), true)['slots']['panel_permissions'];
        $this->assertSame(array_sum(array_map(fn ($p) => count($p['default_positions'] ?? ['admin']), $declared)), $installed['permission_types'], 'every permission is installed with its positions (types)');
        $this->assertSame($migrations, $installed['ran']);
        $this->assertSame(1, $installed['switch_rows']);
        $this->assertSame(5 + count($this->permissions), $installed['records'], 'the four pages, the section and the permissions are recorded as the feature own');
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'), 'installed CLOSED');
        $this->assertTrue(json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true)[self::MODULE]);
        $afterInstall = $this->routes();
        $this->assertTheRoutesAreThere($afterInstall);
        $this->assertSame(['api/banners' => 'Modules\Banners\Http\Controllers\BannerController@index2', 'api/home_carousels' => 'Modules\Banners\Http\Controllers\HomeCarouselController@index'], $this->appUrls(), 'with the module on, only the feature answers');

        // ---- open, use: a row of the main table
        [$code, $out] = $this->runArtisan(['feature:open', self::SLUG]);
        $this->assertSame(0, $code, $out);
        $this->assertSame(1, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'));
        $c->table('home_carousels')->insert(['img' => 'trial.png', 'type' => 'normal', 'input' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $rows = ['carousels' => $c->table('home_carousels')->count()];

        // ---- remove: detaches, deletes nothing
        [$code, $out] = $this->runArtisan(['feature:remove', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame($all, $this->tables(), 'the tables survive');
        $this->assertSame($rows, ['carousels' => $c->table('home_carousels')->count()], 'and so does every row');
        $this->assertSame(
            ['menu' => 0, 'section' => 0, 'permissions' => 0, 'permission_types' => 0, 'records' => 0, 'ran' => $installed['ran'], 'switch_rows' => $installed['switch_rows']],
            $this->footprint(),
            'the remove takes the panel rows, the permissions and their records the feature planted; its migrations and its switch row stay'
        );
        $this->assertFalse(json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true)[self::MODULE]);
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'), 'the switch is closed');
        $this->assertSame([], $this->routes(), 'every route is gone on the next boot');
        $this->assertSame([], $this->appUrls(), 'and the base serves neither banner URL again');
        $this->assertSame(0, $this->hiddenMenuRows(true), 'control (module on): nothing hidden');
        $this->assertSame(0, $this->hiddenMenuRows(false), 'no page of the feature is left to show');

        // ---- install again: no migration, nothing new, nothing dropped, the data and the pages are back
        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG]);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('0 pending migration(s)', $out);
        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame($installed, $this->footprint(), 'a second install plants the same rows again and adds nothing else');
        $this->assertSame($rows, ['carousels' => $c->table('home_carousels')->count()], 'and drops nothing');
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'), 'still closed: opening is the owner\'s step');
        $this->assertSame(0, $this->hiddenMenuRows(true), 'the pages are visible again');
        $this->assertSame($afterInstall, $this->routes());
        [$code, $out] = $this->runArtisan(['migrate', '--pretend', '--force']);
        $this->assertStringContainsString('Nothing to migrate', $out, 'no migration is pending on the server that went through the whole trial');
    }

    /** how many of the feature's menu rows the gate hides, with the module on or off in the scratch statuses file */
    private function hiddenMenuRows(bool $moduleOn): int
    {
        $file = $this->dir . '/gate-statuses.json';
        file_put_contents($file, json_encode(array_merge(json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true), [self::MODULE => $moduleOn])));
        $default = DB::getDefaultConnection();
        DB::setDefaultConnection('b3');
        $switch = DB::connection('b3')->table('app_features')->where('slug', self::SLUG)->value('status');
        try {
            DB::connection('b3')->table('app_features')->where('slug', self::SLUG)->update(['status' => $moduleOn ? 1 : (int) $switch]);
            \App\Services\AppFeatureService::forgetStatus(self::SLUG);
            PanelMenuGate::useDefault(null);
            $gate = new PanelMenuGate(base_path('Modules'), $file);
            $rows = DB::connection('b3')->table('admin_menu')->whereIn('uri', self::LEAVES)->orWhere('title', 'Banners & Splash')->orWhere('uri', 'official_msgs')->get();

            return $rows->filter(fn ($r) => $gate->hides((array) $r))->count();
        } finally {
            DB::connection('b3')->table('app_features')->where('slug', self::SLUG)->update(['status' => (int) $switch]);
            \App\Services\AppFeatureService::forgetStatus(self::SLUG);
            DB::setDefaultConnection($default);
            PanelMenuGate::useDefault(null);
        }
    }
}
