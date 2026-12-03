<?php

declare(strict_types=1);

namespace Modules\Moment\Tests\Feature\Moment;

use App\Features\PanelMenuGate;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Step 1: the moments feature through the REAL commands on an empty server.
 *
 * A scratch database is cloned from the test database's structure (every base table, no row of the moments feature, none of its
 * six tables, none of its panel rows), the real artisan commands run against it with the module switched off in a throw-away
 * modules_statuses.json, and every promise of "one command installs it, one command removes it" is read back from that
 * database and from the router of a fresh boot:
 *
 *   feature:install   the 10 tables, the migrations as Ran, the menu rows, the 23 permissions, a CLOSED switch, the routes
 *   feature:remove    the module off, the routes gone, the switch closed, the menu rows and the permissions deleted (the base's
 *                     change on purpose) - and every table, every row of data and every migration record still there
 *   feature:install   again: no migration, the menu and the permissions restored as they were, nothing dropped
 *
 * The shared test database is only read. The scratch database is dropped at the end.
 */
final class MomentInstallRemoveTest extends TestCase
{
    private const SLUG = 'moments';

    private const TABLES = ['moment', 'moment_galleries', 'moment_user_likes', 'moment_user_comments', 'moment_user_gifts', 'report_moments'];

    private const LEAVES = ['moments', 'report-moments'];

    /** the api uris of the feature: each must be served exactly once while the module is on */
    private const API_URIS = ['api/moment', 'api/moment/{moment_id}/comment', 'api/moment/{moment_id}/like', 'api/moment/{moment_id}/report', 'api/moments/users/{id}/gifts'];

    private string $scratch;

    private string $dir;

    private string $source;

    /** @var array<string,float> */
    private array $seconds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->source = (string) DB::connection()->getDatabaseName();
        $this->scratch = $this->source . '_mo1';
        $this->dir = sys_get_temp_dir() . '/moments-trial-' . bin2hex(random_bytes(4));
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

    /** the permission slugs the feature declares (feature.json is the one list) */
    private function permissions(): array
    {
        $json = json_decode((string) file_get_contents(base_path('Modules/Moment/feature.json')), true);

        return array_map(fn ($p) => $p['key'], $json['slots']['panel_permissions']);
    }

    private function migrationNames(): array
    {
        return array_map(fn ($f) => basename($f, '.php'), glob(base_path('Modules/Moment/Database/Migrations/*.php')) ?: []);
    }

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
        $in = "'" . implode("','", $this->migrationNames()) . "'";
        $perm = "'" . implode("','", $this->permissions()) . "'";
        $leaves = "'" . implode("','", self::LEAVES) . "'";
        foreach ([
            'migrations' => "migration NOT IN ({$in})",
            'admin_roles' => '1=1',
            'admin_permissions' => "slug NOT IN ({$perm})",
            'admin_menu' => "title <> 'Moments' AND uri NOT IN ({$leaves})",
            'settings' => '1=1',
            'configs' => '1=1',
            'app_features' => "slug NOT IN ('moments', 'moment')",
        ] as $table => $where) {
            DB::statement("INSERT INTO {$s}.`{$table}` SELECT * FROM {$src}.`{$table}` WHERE {$where}");
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        config(['database.connections.mo1' => array_merge(config('database.connections.' . config('database.default')), ['database' => $this->scratch])]);
        DB::purge('mo1');
        file_put_contents($this->dir . '/modules_statuses.json', json_encode(array_merge(
            json_decode((string) file_get_contents(base_path('modules_statuses.json')), true),
            ['Moment' => false]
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
            'CACHE_DRIVER' => 'file',
            'CACHE_STORE' => 'file',
        ], null, 300);
        $p->run();
        $this->seconds[$label] = microtime(true) - $t;
        $out = preg_replace('/^.*DEPRECATED.*$/m', '', $p->getOutput() . $p->getErrorOutput());

        return [$p->getExitCode() ?? 1, (string) $out];
    }

    /** @return array{api:int,web:int} the moments routes this boot has (the controller's own class is the identity, not the uri) */
    private function routes(string $label): array
    {
        [$code, $out] = $this->runArtisan($label, ['route:list', '--json']);
        $this->assertSame(0, $code, $out);
        $json = json_decode(substr($out, (int) strpos($out, '[')), true);
        $this->assertIsArray($json, 'route:list --json did not answer: ' . substr($out, 0, 300));

        $api = array_values(array_filter($json, fn ($r) => str_contains((string) ($r['action'] ?? ''), 'Modules\\Moment\\Http\\Controllers\\') && ! str_contains((string) $r['action'], 'Controllers\\web\\') && str_starts_with(ltrim((string) $r['uri'], '/'), 'api/')));
        $web = array_values(array_filter($json, fn ($r) => str_contains((string) ($r['action'] ?? ''), 'Modules\\Moment\\Http\\Controllers\\web\\')));
        if ($api !== []) {
            // the count alone would pass with wrong routes: every uri must be there (a uri may carry several verbs, never the same one twice)
            foreach (self::API_URIS as $uri) {
                $verbs = array_map(fn ($r) => (string) $r['method'], array_filter($api, fn ($r) => ltrim((string) $r['uri'], '/') === $uri));
                $this->assertNotEmpty($verbs, "route {$uri}: " . $label);
                $this->assertSame(count($verbs), count(array_unique($verbs)), "route {$uri} served twice for one verb: " . $label);
            }
        }

        return ['api' => count($api), 'web' => count($web)];
    }

    /** the numbers that must not move when the feature is installed a second time */
    private function footprint(): array
    {
        $c = DB::connection('mo1');
        $permIds = $c->table('admin_permissions')->whereIn('slug', $this->permissions())->pluck('id');

        return [
            'menu' => $c->table('admin_menu')->whereIn('uri', self::LEAVES)->count() + $c->table('admin_menu')->where('title', 'Moments')->count(),
            'permissions' => $permIds->count(),
            'permission_types' => $c->table('permission_types')->whereIn('permission_id', $permIds)->count(),
            'records' => $c->table('feature_panel_rows')->where('feature_slug', self::SLUG)->count(),
            'ran' => $c->table('migrations')->whereIn('migration', $this->migrationNames())->count(),
            'switch_rows' => $c->table('app_features')->where('slug', self::SLUG)->count(),
        ];
    }

    /** @return array<string,bool> */
    private function tables(): array
    {
        $out = [];
        foreach (self::TABLES as $t) {
            $out[$t] = DB::connection('mo1')->getSchemaBuilder()->hasTable($t);
        }

        return $out;
    }

    public function test_install_open_remove_and_install_again_on_an_empty_server(): void
    {
        $this->buildTheEmptyServer();
        $c = DB::connection('mo1');
        $none = array_fill_keys(self::TABLES, false);
        $all = array_fill_keys(self::TABLES, true);
        $perms = count($this->permissions());
        $migrations = count($this->migrationNames());

        // ---- the server really is empty of the feature
        $this->assertSame($none, $this->tables());
        $this->assertSame(['menu' => 0, 'permissions' => 0, 'permission_types' => 0, 'records' => 0, 'ran' => 0, 'switch_rows' => 0], $this->footprint());
        $this->assertSame(['api' => 0, 'web' => 0], $this->routes('routes (module off)'), 'a switched-off module serves no moments route');

        // ---- plan: reads, writes nothing
        [$code, $out] = $this->runArtisan('feature:install (dry-run)', ['feature:install', self::SLUG]);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('will be created CLOSED', $out);
        $this->assertSame($none, $this->tables(), 'a dry-run creates nothing');

        // ---- install
        [$code, $out] = $this->runArtisan('feature:install --apply', ['feature:install', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame($all, $this->tables(), 'all six tables exist');
        $installed = $this->footprint();
        $this->assertSame(
            ['menu' => 3, 'permissions' => $perms, 'permission_types' => $perms, 'records' => $perms + 3, 'ran' => $migrations, 'switch_rows' => 1],
            $installed,
            'the whole panel of the feature, planted by the command'
        );
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'), 'installed CLOSED');
        $this->assertSame(
            ['Moments List', 'Moment Reports'],
            $c->table('admin_menu')->whereIn('uri', self::LEAVES)->orderBy('order')->pluck('title')->all()
        );
        $this->assertTrue(json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true)['Moment']);
        $routes = $this->routes('routes (after install)');
        $this->assertGreaterThan(5, $routes['api'], 'the moments api routes exist on the next boot');
        $this->assertGreaterThan(0, $routes['web'], 'and the moments panel routes');

        // ---- open, use: a row of a table (its author holds the FK)
        [$code, $out] = $this->runArtisan('feature:open', ['feature:open', self::SLUG]);
        $this->assertSame(0, $code, $out);
        $this->assertSame(1, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'));
        $one = (int) $c->table('users')->insertGetId(['coin_balance' => 123456789012]);
                        $c->table('moment')->insert(['user_id' => $one, 'description' => 'kept', 'created_at' => now(), 'updated_at' => now()]);
        $rows = ['users.coin_balance' => (string) $c->table('users')->sum('coin_balance'), 'moments' => $c->table('moment')->count()];

        // ---- remove: detaches, deletes nothing
        [$code, $out] = $this->runArtisan('feature:remove --apply', ['feature:remove', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame($all, $this->tables(), 'the tables survive');
        $this->assertSame($rows, ['users.coin_balance' => (string) $c->table('users')->sum('coin_balance'), 'moments' => $c->table('moment')->count()], 'and so does every row');
        $this->assertSame(
            ['menu' => 0, 'permissions' => 0, 'permission_types' => 0, 'records' => 0, 'ran' => $migrations, 'switch_rows' => 1],
            $this->footprint(),
            'remove deletes the menu rows, the permissions and their records; the migrations stay Ran and the switch row stays'
        );
        $this->assertFalse(json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true)['Moment']);
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'), 'the switch is closed');
        $this->assertSame(['api' => 0, 'web' => 0], $this->routes('routes (after remove)'), 'the moments routes are gone on the next boot');
        $this->assertSame(0, $c->table('admin_menu')->whereIn('uri', self::LEAVES)->count() + $c->table('admin_menu')->where('title', 'Moments')->count(), 'no menu row is left to show');

        // ---- install again: no migration, nothing new, nothing dropped
        [$code, $out] = $this->runArtisan('feature:install again (dry-run)', ['feature:install', self::SLUG]);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('0 pending migration(s)', $out);
        [$code, $out] = $this->runArtisan('feature:install again', ['feature:install', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame($installed, $this->footprint(), 'a second install restores the menu, the permissions and the records as the first one planted them');
        $this->assertSame($rows, ['users.coin_balance' => (string) $c->table('users')->sum('coin_balance'), 'moments' => $c->table('moment')->count()], 'and drops nothing');
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'), 'still closed: opening is the owner\'s step');
        $this->assertSame(0, $this->hiddenMenuRows(true), 'the restored menu rows are visible');
        $this->assertSame($routes, $this->routes('routes (after reinstall)'));
        [$code, $out] = $this->runArtisan('migrate --pretend', ['migrate', '--pretend', '--force']);
        $this->assertStringContainsString('Nothing to migrate', $out, 'no migration is pending on the server that went through the whole trial');

        fwrite(STDERR, "\nMoments install/remove timings (seconds): " . json_encode(array_map(fn ($v) => round($v, 1), $this->seconds)) . "\n");
    }

    /** how many of the feature's menu rows the gate hides, with the module on or off in the scratch statuses file */
    private function hiddenMenuRows(bool $moduleOn): int
    {
        $file = $this->dir . '/gate-statuses.json';
        file_put_contents($file, json_encode(array_merge(json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true), ['Moment' => $moduleOn])));
        $default = DB::getDefaultConnection();
        DB::setDefaultConnection('mo1');
        try {
            // the gate also hides the rows of a feature whose switch is closed, and the remove just closed it: the "module on" control opens the
            // switch of the scratch server for the question (FeatureSwitch keeps its answer a couple of seconds and the status stays cached, so
            // without this the control passed only when the earlier answer was still remembered)
            $switch = DB::connection('mo1')->table('app_features')->where('slug', self::SLUG)->value('status');
            DB::connection('mo1')->table('app_features')->where('slug', self::SLUG)->update(['status' => $moduleOn ? 1 : (int) $switch]);
            \App\Services\AppFeatureService::forgetStatus(self::SLUG);
            PanelMenuGate::useDefault(null);
            $gate = new PanelMenuGate(base_path('Modules'), $file);
            $rows = DB::connection('mo1')->table('admin_menu')->whereIn('uri', self::LEAVES)->orWhere('title', 'Moments')->get();

            return $rows->filter(fn ($r) => $gate->hides((array) $r))->count();
        } finally {
            DB::connection('mo1')->table('app_features')->where('slug', self::SLUG)->update(['status' => (int) $switch]);
            \App\Services\AppFeatureService::forgetStatus(self::SLUG);
            DB::setDefaultConnection($default);
            PanelMenuGate::useDefault(null);
        }
    }
}
