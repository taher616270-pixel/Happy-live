<?php

declare(strict_types=1);

namespace Modules\Invitation\Tests\Feature\Invitation;

use App\Features\PanelMenuGate;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Step 1 / I3: the invitation feature through the REAL commands on an empty server.
 *
 * A scratch database is cloned from the test database's structure (every base table, no row of the invitation feature,
 * none of its two tables, none of its panel rows), the real artisan commands run against it with the module switched
 * off in a throw-away modules_statuses.json, and every promise of "one command installs it, one command removes it" is
 * read back from that database and from the router of a fresh boot:
 *
 *   feature:install   the 2 tables, every migration as Ran, the menu rows, the 6 permissions, the setting, a CLOSED
 *                     switch, the 5 API routes (only after the module is on)
 *   feature:remove    the module off, the 5 routes gone, the switch closed, the panel the feature planted removed (the menu
 *                     rows, the permissions and their ownership records - FeatureRemover does it on purpose) - and every table,
 *                     every row, every migration record and setting still there
 *   feature:install   again: no migration, the panel planted again with the very same counts, nothing dropped, the menu back
 *
 * The shared test database is only read. The scratch database is dropped at the end.
 */
final class InvitationInstallRemoveTest extends TestCase
{
    private const SLUG = 'invite_code';

    private const API_URIS = [
        'explain-invitation', 'user-earn-from-invitation', 'add-code-invitation', 'invitations/summary',
        'invitations/extract',
    ];

    private const TABLES = ['user_code_invitations', 'user_earn_invitations'];

    /** the panel counts the manifest promises, read from feature.json (not a number typed here) */
    private function manifestPanel(): array
    {
        $slots = json_decode((string) file_get_contents(base_path('Modules/Invitation/feature.json')), true)['slots'];
        $menu = 0;
        foreach ($slots['panel_menu'] as $m) {
            $menu += 1 + count($m['children'] ?? []);
        }

        return ['menu' => $menu, 'permissions' => count($slots['panel_permissions'])];
    }

    private const PERMISSIONS = ['browse-user-parent', 'browse-invitation-code', 'browse-invitation-code-setting', 'edit-invitation-code-setting', 'invite-switch-users', 'invite-switch-hosts'];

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
        $this->dir = sys_get_temp_dir() . '/invitation-trial-' . bin2hex(random_bytes(4));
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
        $mine = array_map(fn ($f) => basename($f, '.php'), glob(base_path('Modules/Invitation/Database/Migrations/*.php')) ?: []);
        $in = "'" . implode("','", $mine) . "'";
        $perm = "'" . implode("','", self::PERMISSIONS) . "'";
        foreach ([
            'migrations' => "migration NOT IN ({$in})",
            'admin_roles' => '1=1',
            'admin_permissions' => "slug NOT IN ({$perm})",
            'admin_menu' => "title <> 'Invitation Code' AND uri NOT IN ('parent-users','invitation-code/settings')",
            'settings' => '1=1',
            'configs' => "name <> 'invitation_code_date'",
            'app_features' => "slug <> '" . self::SLUG . "'",
        ] as $table => $where) {
            DB::statement("INSERT INTO {$s}.`{$table}` SELECT * FROM {$src}.`{$table}` WHERE {$where}");
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        config(['database.connections.i3' => array_merge(config('database.connections.' . config('database.default')), ['database' => $this->scratch])]);
        DB::purge('i3');
        file_put_contents($this->dir . '/modules_statuses.json', json_encode(array_merge(
            json_decode((string) file_get_contents(base_path('modules_statuses.json')), true),
            ['Invitation' => false]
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

    /** the invitation routes this boot has (the controller's own class is the identity, not the uri) */
    private function routes(string $label): int
    {
        [$code, $out] = $this->runArtisan($label, ['route:list', '--json']);
        $this->assertSame(0, $code, $out);
        $json = json_decode(substr($out, (int) strpos($out, '[')), true);
        $this->assertIsArray($json, 'route:list --json did not answer: ' . substr($out, 0, 300));

        $mine = array_values(array_filter($json, fn ($r) => str_contains((string) ($r['action'] ?? ''), 'Modules\\Invitation\\Http\\Controllers\\InvitationController')));
        if ($mine !== []) {
            // the count alone would pass with 5 wrong routes: every one of the 5 URLs must be there, each exactly once
            foreach (self::API_URIS as $uri) {
                $this->assertCount(1, array_filter($mine, fn ($r) => str_ends_with(ltrim((string) $r['uri'], '/'), $uri)), "route {$uri}: " . $label);
            }
        }

        return count($mine);
    }

    /** the numbers that must not move when the feature is installed a second time */
    private function footprint(): array
    {
        $c = DB::connection('i3');

        return [
            'menu' => $c->table('admin_menu')->whereIn('uri', ['parent-users', 'invitation-code/settings'])->count() + $c->table('admin_menu')->where('title', 'Invitation Code')->count(),
            'permissions' => $c->table('admin_permissions')->whereIn('slug', self::PERMISSIONS)->count(),
            'permission_types' => $c->table('permission_types')->whereIn('permission_id', $c->table('admin_permissions')->whereIn('slug', self::PERMISSIONS)->pluck('id'))->count(),
            'records' => $c->table('feature_panel_rows')->where('feature_slug', self::SLUG)->count(),
            'ran' => $c->table('migrations')->whereIn('migration', array_map(fn ($f) => basename($f, '.php'), glob(base_path('Modules/Invitation/Database/Migrations/*.php')) ?: []))->count(),
            'switch_rows' => $c->table('app_features')->where('slug', self::SLUG)->count(),
            'setting' => $c->table('configs')->where('name', 'invitation_code_date')->count(),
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
        $this->assertSame([self::TABLES[0] => false, self::TABLES[1] => false], $this->tables());
        $this->assertSame(['menu' => 0, 'permissions' => 0, 'permission_types' => 0, 'records' => 0, 'ran' => 0, 'switch_rows' => 0, 'setting' => 0], $this->footprint());
        $this->assertSame(0, $this->routes('routes (module off)'), 'a switched-off module serves none of the 5 routes');

        // ---- plan: reads, writes nothing
        $migrations = count(glob(base_path('Modules/Invitation/Database/Migrations/*.php')) ?: []);
        [$code, $out] = $this->runArtisan('feature:install (dry-run)', ['feature:install', self::SLUG]);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('will be created CLOSED', $out);
        $this->assertSame($migrations, substr_count($out, 'migrate '), 'every migration file of the module is listed, once: ' . $out);
        $this->assertSame([self::TABLES[0] => false, self::TABLES[1] => false], $this->tables(), 'a dry-run creates nothing');

        // ---- install
        [$code, $out] = $this->runArtisan('feature:install --apply', ['feature:install', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame([self::TABLES[0] => true, self::TABLES[1] => true], $this->tables(), 'both tables exist');
        $installed = $this->footprint();
        $panel = $this->manifestPanel();
        $this->assertSame(['menu' => 3, 'permissions' => 6], $panel, 'the manifest promises 3 menu rows and 6 permissions');
        $this->assertSame(['menu' => $panel['menu'], 'permissions' => $panel['permissions'], 'permission_types' => 6, 'records' => 10, 'ran' => $migrations, 'switch_rows' => 1, 'setting' => 1], $installed, 'the whole panel of the feature, planted by the command');
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'), 'installed CLOSED');
        $this->assertSame(['Invitations Log', 'Invitation Code Settings'], $c->table('admin_menu')->whereIn('uri', ['parent-users', 'invitation-code/settings'])->orderBy('order')->pluck('title')->all());
        $this->assertSame(['browse-user-parent', 'browse-invitation-code-setting'], $c->table('admin_menu')->whereIn('uri', ['parent-users', 'invitation-code/settings'])->orderBy('order')->pluck('permission')->all());
        $this->assertTrue(json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true)['Invitation']);
        $this->assertSame(5, $this->routes('routes (after install)'), 'the 5 invitation routes exist on the next boot');

        // ---- open, use: a row of each table (a user holds the FK)
        [$code, $out] = $this->runArtisan('feature:open', ['feature:open', self::SLUG]);
        $this->assertSame(0, $code, $out);
        $this->assertSame(1, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'));
        $user = (int) $c->table('users')->insertGetId(['coin_balance' => 123456789012]);
        $c->table('user_code_invitations')->insert(['user_id' => $user]);
        $rows = ['users.coin_balance' => (string) $c->table('users')->sum('coin_balance'), 'codes' => $c->table('user_code_invitations')->count()];

        // ---- remove: detaches, deletes no data; takes the panel it planted with it
        [$code, $out] = $this->runArtisan('feature:remove --apply', ['feature:remove', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame([self::TABLES[0] => true, self::TABLES[1] => true], $this->tables(), 'the tables survive');
        $this->assertSame($rows, ['users.coin_balance' => (string) $c->table('users')->sum('coin_balance'), 'codes' => $c->table('user_code_invitations')->count()], 'and so does every row');
        // FeatureRemover removes the panel the feature planted: menu rows, permissions (+ their types), the records of both.
        // What is not panel stays: the migration records, the switch row, the setting.
        $afterRemove = $this->footprint();
        $this->assertSame(0, $afterRemove['menu'], 'the menu rows are removed');
        $this->assertSame(0, $afterRemove['permissions'], 'the permissions are removed');
        $this->assertSame(0, $afterRemove['permission_types'], 'and their types');
        $this->assertSame(0, $c->table('feature_panel_rows')->where('feature_slug', self::SLUG)->whereIn('kind', ['menu', 'permission'])->count(), 'and the ownership records of both');
        $this->assertSame($installed['ran'], $afterRemove['ran'], 'no migration record deleted');
        $this->assertSame($installed['switch_rows'], $afterRemove['switch_rows'], 'the switch row stays');
        $this->assertSame($installed['setting'], $afterRemove['setting'], 'the setting stays');
        $this->assertFalse(json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true)['Invitation']);
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'), 'the switch is closed');
        $this->assertSame(0, $this->routes('routes (after remove)'), 'the 5 routes are gone on the next boot');
        $this->assertSame(0, $this->hiddenMenuRows(false), 'nothing of the feature is left in the panel to hide');

        // ---- install again: no migration, nothing new, nothing dropped, the data and the menu are back
        [$code, $out] = $this->runArtisan('feature:install again (dry-run)', ['feature:install', self::SLUG]);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('0 pending migration(s)', $out);
        $this->assertSame(0, substr_count($out, 'migrate '), 'nothing is pending: the plan lists no migration: ' . $out);
        [$code, $out] = $this->runArtisan('feature:install again', ['feature:install', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame($installed, $this->footprint(), 'the second install plants the panel again with the very same counts (and nothing twice)');
        $this->assertSame($rows, ['users.coin_balance' => (string) $c->table('users')->sum('coin_balance'), 'codes' => $c->table('user_code_invitations')->count()], 'and drops nothing');
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'), 'still closed: opening is the owner\'s step');
        $this->assertSame($panel['menu'], $this->hiddenMenuRows(true), 'module on, switch closed: the closed switch hides the menu rows');
        $this->setSwitch(1);
        $this->assertSame(0, $this->hiddenMenuRows(true), 'the menu is visible again (module on, switch open)');
        $this->setSwitch(0);
        $this->assertSame(5, $this->routes('routes (after reinstall)'));
        [$code, $out] = $this->runArtisan('migrate --pretend', ['migrate', '--pretend', '--force']);
        $this->assertStringContainsString('Nothing to migrate', $out, 'no migration is pending on the server that went through the whole trial');

        fwrite(STDERR, "\nI3 timings (seconds): " . json_encode(array_map(fn ($v) => round($v, 1), $this->seconds)) . "\n");
    }

    /** the switch row of the scratch server, and the answers this process holds for it dropped */
    private function setSwitch(int $status): void
    {
        DB::connection('i3')->table('app_features')->where('slug', self::SLUG)->update(['status' => $status]);
        \Illuminate\Support\Facades\Cache::forget('app_feature_status_' . self::SLUG);
        \App\Support\FeatureSwitch::flush();
    }

    /** how many of the feature's menu rows the gate hides, with the module on or off in the scratch statuses file */
    private function hiddenMenuRows(bool $moduleOn): int
    {
        $file = $this->dir . '/gate-statuses.json';
        file_put_contents($file, json_encode(array_merge(json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true), ['Invitation' => $moduleOn])));
        $default = DB::getDefaultConnection();
        DB::setDefaultConnection('i3');
        try {
            PanelMenuGate::useDefault(null);
            $gate = new PanelMenuGate(base_path('Modules'), $file);
            $rows = DB::connection('i3')->table('admin_menu')->whereIn('uri', ['parent-users', 'invitation-code/settings'])->orWhere('title', 'Invitation Code')->get();

            return $rows->filter(fn ($r) => $gate->hides((array) $r))->count();
        } finally {
            DB::setDefaultConnection($default);
            PanelMenuGate::useDefault(null);
        }
    }
}
