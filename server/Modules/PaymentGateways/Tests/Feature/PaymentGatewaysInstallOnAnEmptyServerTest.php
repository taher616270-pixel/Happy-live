<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * A buyer installs the payment gateways for the first time: the REAL `feature:install payment_gateways --apply --no-interaction`
 * runs on a server that never had it, then every gateway add-on is installed on top (they live inside this feature: the charge
 * agency has no module of its own, its tables and screens are this feature's).
 *
 * A scratch database is cloned from the test database's structure (every base table, none of the gateway tables, none of the
 * columns this feature adds to a base table, no row of its own), the artisan command runs against it with the modules switched off
 * in a throw-away modules_statuses.json, and what the buyer is promised is read back from that database: exit code 0 (the
 * installer's destructive-migration check lets the module's own old migrations through), the tables, every migration marked Ran,
 * a CLOSED switch.
 *
 * The installer trusts those old migrations only for the signed build of the module, so this test also fails when the module was
 * changed and not signed again: sign it (feature:catalogue payment_gateways --sign) before reading a red here as a real fault.
 * The shared test database is only read. The scratch database is dropped at the end.
 */
final class PaymentGatewaysInstallOnAnEmptyServerTest extends TestCase
{
    private const SLUG = 'payment_gateways';

    private const MODULE = 'PaymentGateways';

    /** gateway add-on slug => module folder */
    private const ADDONS = [
        'payment_stripe' => 'PaymentStripe',
        'payment_opay' => 'PaymentOpay',
        'payment_cashfree' => 'PaymentCashFree',
        'payment_google_play' => 'PaymentGooglePlay',
        'payment_paypal' => 'PaymentPayPal',
        'payment_nowpayments' => 'PaymentNowPayments',
        'payment_codapay' => 'PaymentCodapay',
    ];

    /** the columns this feature adds to a base table: a server that never had it has none of them */
    private const OWN_COLUMNS = [
        'users' => ['charge_status', 'total_charge_coins', 'sub_charger_coins', 'earnings_transfer_enabled'],
        'admin_users' => ['is_frozen_wallet'],
    ];

    private string $scratch;

    private string $source;

    private string $dir;

    /** @var list<string> */
    private array $tables;

    /** @var list<string> */
    private array $permissions;

    /** @var list<string> */
    private array $leaves;

    protected function setUp(): void
    {
        parent::setUp();
        $this->source = (string) DB::connection()->getDatabaseName();
        $this->scratch = $this->source . '_ci';
        $this->dir = sys_get_temp_dir() . '/pg-install-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0777, true);
        $manifest = json_decode((string) file_get_contents(base_path('Modules/PaymentGateways/feature.json')), true);
        $this->tables = array_values($manifest['slots']['data']['tables']);
        $this->permissions = array_column($manifest['slots']['panel_permissions'], 'key');
        $this->leaves = [];
        foreach ($manifest['slots']['panel_menu'] as $section) {
            foreach ($section['children'] ?? [] as $child) {
                $this->leaves[] = (string) $child['uri'];
            }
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

    private function quoted(array $values): string
    {
        return "'" . implode("','", array_map(fn ($v) => str_replace("'", "''", (string) $v), $values)) . "'";
    }

    /** @return list<string> */
    private function migrationNames(string $module): array
    {
        return array_map(fn ($f) => basename($f, '.php'), glob(base_path("Modules/{$module}/Database/Migrations/*.php")) ?: []);
    }

    /** the base as a server that never had the gateways: structure of everything, rows of the few tables the commands read */
    private function buildTheEmptyServer(): void
    {
        DB::statement('DROP DATABASE IF EXISTS `' . $this->scratch . '`');
        DB::statement('CREATE DATABASE `' . $this->scratch . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $s = '`' . $this->scratch . '`';
        $src = '`' . $this->source . '`';
        $skip = array_merge($this->tables, ['nowpayments_orders', 'agent_salary_requests']);
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach (DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $row) {
            $table = (string) array_values((array) $row)[0];
            if (in_array($table, $skip, true)) {
                continue;
            }
            DB::statement("CREATE TABLE {$s}.`{$table}` LIKE {$src}.`{$table}`");
        }
        $mine = array_merge($this->migrationNames(self::MODULE), ...array_map(fn ($m) => $this->migrationNames($m), array_values(self::ADDONS)));
        $perm = $this->quoted($this->permissions);
        $leaves = $this->quoted($this->leaves);
        $slugs = $this->quoted(array_merge([self::SLUG], array_keys(self::ADDONS)));
        foreach ([
            'migrations' => 'migration NOT IN (' . $this->quoted($mine) . ')',
            'admin_roles' => '1=1',
            'admin_permissions' => "slug NOT IN ({$perm})",
            'admin_menu' => "(uri IS NULL AND title <> 'Charging') OR uri NOT IN ({$leaves})",
            'settings' => '1=1',
            'configs' => '1=1',
            'app_features' => "slug NOT IN ({$slugs})",
        ] as $table => $where) {
            DB::statement("INSERT INTO {$s}.`{$table}` SELECT * FROM {$src}.`{$table}` WHERE {$where}");
        }
        // the test database already ran the gateways: the columns the module adds to a base table are not there on a server that never had it
        foreach (self::OWN_COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                if (DB::getSchemaBuilder()->hasColumn($table, $column)) {
                    DB::statement("ALTER TABLE {$s}.`{$table}` DROP COLUMN `{$column}`");
                }
            }
        }
        // and a server that never had a phone login has no users.phone either: nothing of the gateways may need it
        if (DB::getSchemaBuilder()->hasColumn('users', 'phone')) {
            DB::statement("ALTER TABLE {$s}.`users` DROP COLUMN `phone`");
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        config(['database.connections.ci' => array_merge(config('database.connections.' . config('database.default')), ['database' => $this->scratch])]);
        DB::purge('ci');
        $off = [self::MODULE => false];
        foreach (self::ADDONS as $module) {
            $off[$module] = false;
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
        ], null, 900);
        $p->setInput('');
        $p->run();
        $out = preg_replace('/^.*DEPRECATED.*$/m', '', $p->getOutput() . $p->getErrorOutput());

        return [$p->getExitCode() ?? 1, (string) $out];
    }

    private function hasTable(string $table): bool
    {
        return DB::connection('ci')->getSchemaBuilder()->hasTable($table);
    }

    public function test_the_first_install_on_an_empty_server_passes_and_leaves_the_module_closed(): void
    {
        $this->buildTheEmptyServer();
        $c = DB::connection('ci');
        $own = $this->migrationNames(self::MODULE);

        foreach ($this->tables as $t) {
            $this->assertFalse($this->hasTable($t), "the server really is empty of {$t}");
        }
        $this->assertSame(0, $c->table('migrations')->whereIn('migration', $own)->count());
        $this->assertFalse($c->getSchemaBuilder()->hasColumn('users', 'charge_status'), 'the structure of the gateways is not on the empty server');

        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG, '--no-interaction']);
        $this->assertSame(0, $code, $out);
        $this->assertSame(count($own), substr_count($out, 'migrate '), 'every migration of the module is listed: ' . $out);
        $this->assertFalse($this->hasTable('coin_logs'), 'a dry-run creates nothing');

        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG, '--apply', '--force', '--no-interaction']);
        $this->assertSame(0, $code, $out);
        $this->assertStringNotContainsString('destructive migration', $out);
        $this->assertMatchesRegularExpression('/installed: .*' . self::SLUG . '/', $out);

        // agent_salary_requests is created by 2024_05_28 and renamed to agent_earning_withdrawal_requests by the replay of 2026_10_04: the manifest lists both names
        // the backup tables of the upgrades (..._backup_<date>) are made by the migration only when it has rows to keep: a clean install owns none of them
        $upgradeOnly = array_filter($this->tables, fn ($t) => str_contains($t, '_backup'));
        foreach (array_diff($this->tables, ['agent_salary_requests'], $upgradeOnly) as $t) {
            $this->assertTrue($this->hasTable($t), "the install created {$t}");
        }
        $this->assertSame(count($own), $c->table('migrations')->whereIn('migration', $own)->count(), 'every migration is marked Ran');
        $this->assertSame(1, $c->table('app_features')->where('slug', self::SLUG)->count());
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'), 'installed CLOSED');
        $this->assertTrue(json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true)[self::MODULE]);

        foreach (self::ADDONS as $slug => $module) {
            [$code, $out] = $this->runArtisan(['feature:install', $slug, '--apply', '--force', '--no-interaction']);
            $this->assertSame(0, $code, "{$slug}: " . $out);
            $this->assertStringNotContainsString('destructive migration', $out, $slug);
            $this->assertSame(1, $c->table('app_features')->where('slug', $slug)->count(), "{$slug} has its switch row");
            $this->assertSame(0, (int) $c->table('app_features')->where('slug', $slug)->value('status'), "{$slug} installed CLOSED");
            $names = $this->migrationNames($module);
            $this->assertSame(count($names), $c->table('migrations')->whereIn('migration', $names)->count(), "{$slug}: every migration is marked Ran");
            $this->assertTrue(json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true)[$module], "{$slug} is on in the status file");
        }
        $this->assertTrue($this->hasTable('nowpayments_orders'), 'the NowPayments add-on created its table');
    }
}
