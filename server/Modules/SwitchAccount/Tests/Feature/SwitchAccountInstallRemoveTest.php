<?php

declare(strict_types=1);

namespace Modules\SwitchAccount\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Account switching as a feature, through the REAL commands on an empty server (the pattern of LevelsInstallRemoveTest).
 *
 * A scratch database is cloned from the test database's structure (every base table, not user_accounts, no
 * migration row of the module), the real artisan commands run against it with the module switched off in a throw-away
 * modules_statuses.json, and each promise is read back from that database:
 *
 *   feature:install   user_accounts, the module's migrations as Ran, a CLOSED switch, the screen's menu row and permissions
 *   feature:remove    the module off, the switch closed - every table and every row still there
 *   feature:install   again: no migration, no new row, nothing dropped
 *
 * The shared test database is only read. The scratch database is dropped at the end.
 */
final class SwitchAccountInstallRemoveTest extends TestCase
{
    private const SLUG = 'account_switch';

    private const TABLES = ['user_accounts'];

    private string $scratch;

    private string $dir;

    private string $source;

    protected function setUp(): void
    {
        parent::setUp();
        $this->source = (string) DB::connection()->getDatabaseName();
        $this->scratch = $this->source . '_sw';
        $this->dir = sys_get_temp_dir() . '/switch-account-trial-' . bin2hex(random_bytes(4));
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

    /** @return list<string> the module's migration names */
    private function mine(): array
    {
        return array_map(fn ($f) => basename($f, '.php'), glob(base_path('Modules/SwitchAccount/Database/Migrations/*.php')) ?: []);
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
            if (in_array($table, self::TABLES, true)) {
                continue;
            }
            DB::statement("CREATE TABLE {$s}.`{$table}` LIKE {$src}.`{$table}`");
        }
        $in = "'" . implode("','", $this->mine()) . "'";
        foreach (['migrations' => "migration NOT IN ({$in})", 'admin_roles' => '1=1', 'admin_menu' => '1=1', 'settings' => '1=1', 'configs' => '1=1', 'app_features' => "slug <> '" . self::SLUG . "'"] as $table => $where) {
            DB::statement("INSERT INTO {$s}.`{$table}` SELECT * FROM {$src}.`{$table}` WHERE {$where}");
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        config(['database.connections.sw' => array_merge(config('database.connections.' . config('database.default')), ['database' => $this->scratch])]);
        DB::purge('sw');
        file_put_contents($this->dir . '/modules_statuses.json', json_encode(array_merge(
            json_decode((string) file_get_contents(base_path('modules_statuses.json')), true),
            ['SwitchAccount' => false]
        )));
    }

    /** @return array{0:int,1:string} */
    private function runArtisan(array $args): array
    {
        $p = new Process(array_merge([PHP_BINARY, base_path('artisan')], $args), base_path(), [
            'DB_DATABASE' => $this->scratch,
            'APP_ENV' => 'testing',
            ...$this->childCacheEnv(),
            'MODULES_STATUSES_FILE' => $this->dir . '/modules_statuses.json',
        ], null, 300);
        $p->run();

        return [$p->getExitCode() ?? 1, (string) preg_replace('/^.*DEPRECATED.*$/m', '', $p->getOutput() . $p->getErrorOutput())];
    }

    /** @return array<string,bool> */
    private function tables(): array
    {
        $out = [];
        foreach (self::TABLES as $t) {
            $out[$t] = DB::connection('sw')->getSchemaBuilder()->hasTable($t);
        }

        return $out;
    }

    private function footprint(): array
    {
        $c = DB::connection('sw');

        return [
            'ran' => $c->table('migrations')->whereIn('migration', $this->mine())->count(),
            'switch_rows' => $c->table('app_features')->where('slug', self::SLUG)->count(),
        ];
    }

    public function test_install_open_remove_and_install_again_on_an_empty_server(): void
    {
        $this->buildTheEmptyServer();
        $c = DB::connection('sw');
        $none = array_fill_keys(self::TABLES, false);
        $all = array_fill_keys(self::TABLES, true);

        $this->assertSame($none, $this->tables());
        $this->assertSame(['ran' => 0, 'switch_rows' => 0], $this->footprint());

        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG]);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('will be created CLOSED', $out);
        $this->assertSame($none, $this->tables(), 'a dry-run creates nothing');

        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame($all, $this->tables(), 'user_accounts exists');
        $installed = $this->footprint();
        $this->assertSame(count($this->mine()), $installed['ran']);
        $this->assertSame(1, $installed['switch_rows']);
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'), 'installed CLOSED');
        $this->assertSame(1, $c->table('admin_menu')->where('uri', 'account-switch/settings')->count(), 'the screen menu row is planted');
        $this->assertSame(2, $c->table('admin_permissions')->whereIn('slug', ['account_switch.browse-account-limit', 'account_switch.edit-account-limit'])->count());
        $this->assertTrue(json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true)['SwitchAccount']);

        [$code, $out] = $this->runArtisan(['feature:open', self::SLUG]);
        $this->assertSame(0, $code, $out);
        $this->assertSame(1, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'));
        $c->statement('SET FOREIGN_KEY_CHECKS=0');
        $c->table('user_accounts')->insert(['parent_user_id' => 1, 'child_user_id' => 2, 'key' => 'k-1', 'created_at' => now(), 'updated_at' => now()]);
        $rows = $c->table('user_accounts')->count();

        [$code, $out] = $this->runArtisan(['feature:remove', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame($all, $this->tables(), 'the tables survive');
        $this->assertSame($rows, $c->table('user_accounts')->count(), 'and so does every row');
        $this->assertSame($installed, $this->footprint());
        $this->assertFalse(json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true)['SwitchAccount']);
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'), 'the switch is closed');

        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG]);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('0 pending migration(s)', $out);
        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame($installed, $this->footprint(), 'a second install adds no row anywhere');
        $this->assertSame($rows, $c->table('user_accounts')->count(), 'and drops nothing');
        [, $out] = $this->runArtisan(['migrate', '--pretend', '--force']);
        $this->assertStringContainsString('Nothing to migrate', $out);
    }

    /**
     * The guard of the base: the module is off on an EMPTY server (never installed: no user_accounts), and a login still answers 200,
     * records the device in the base's user_devices_histories, and the three switching routes are gone.
     */
    public function test_a_login_still_answers_200_with_the_module_off_on_an_empty_server(): void
    {
        $this->buildTheEmptyServer();
        $c = DB::connection('sw');
        $this->assertFalse($c->getSchemaBuilder()->hasTable('user_accounts'));
        $this->assertTrue($c->getSchemaBuilder()->hasTable('user_devices_histories'), 'the device history is the base\'s table');

        $phone = '+2010' . random_int(10000000, 99999999);
        // the account lives in the scratch database only: nothing is written to the shared test database
        $userId = (int) $c->table('users')->insertGetId([
            'name' => 'zein', 'uid' => 'zs-' . bin2hex(random_bytes(4)), 'phone' => $phone,
            'password' => \Illuminate\Support\Facades\Hash::make('Correct-Horse-1'), 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = (object) ['id' => $userId];

        $device = 'empty-server-device-' . bin2hex(random_bytes(3));
        $login = $this->runScript([$phone, 'Correct-Horse-1', $device]);
        $this->assertSame(200, $login['status'], $login['body']);
        $this->assertTrue((bool) json_decode($login['body'], true)['success'], $login['body']);
        $this->assertNotEmpty(json_decode($login['body'], true)['data']['auth_token']);
        $this->assertSame(1, $c->table('user_devices_histories')->where('user_id', $user->id)->where('device_token', $device)->count());

        foreach (['/api/add-account', '/api/switch-account', '/api/my-accounts'] as $uri) {
            $this->assertSame(404, $this->runScript([$phone, 'x', $device, $uri])['status'], $uri . ' does not exist without the feature');
        }
    }

    /** @return array{status:int, body:string} */
    private function runScript(array $args): array
    {
        $p = new Process(array_merge([PHP_BINARY, base_path('Modules/SwitchAccount/Tests/Fixtures/switch-account/login-through-the-http-kernel.php')], $args), base_path(), [
            'DB_DATABASE' => $this->scratch,
            'APP_ENV' => 'testing',
            ...$this->childCacheEnv(),
            'MODULES_STATUSES_FILE' => $this->dir . '/modules_statuses.json',
        ], null, 300);
        $p->run();
        $out = (string) preg_replace('/^.*DEPRECATED.*$/m', '', $p->getOutput());
        [$status, $body] = array_pad(explode("\n", ltrim($out), 2), 2, '');

        return ['status' => (int) $status, 'body' => trim($body) . $p->getErrorOutput()];
    }
}
