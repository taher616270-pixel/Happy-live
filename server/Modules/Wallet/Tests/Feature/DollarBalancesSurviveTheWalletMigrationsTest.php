<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * the wallet's migrations (the dollar wallet's included, they were the add-on wallet_dollars's until 1.15.0) run over a server whose six dollar
 * tables hold balances: not one row is lost, changed or renumbered (ids and AUTO_INCREMENT included).
 *
 * A scratch database is cloned from the test database's structure (data only of the few tables the commands read), the balances are put
 * in it, and the artisan commands run against it with a throw-away modules_statuses.json. The shared test database is only read.
 */
final class DollarBalancesSurviveTheWalletMigrationsTest extends TestCase
{
    private const MODULE = 'Wallet';

    private const TABLES = ['users_wallets', 'wallet_logs', 'user_withdrawals', 'wallet_templates', 'wallet_fields', 'usd_transfers'];

    private string $scratch;

    private string $dir;

    private string $source;

    protected function setUp(): void
    {
        parent::setUp();
        $this->source = (string) DB::connection()->getDatabaseName();
        $this->scratch = $this->source . '_wd';
        $this->dir = sys_get_temp_dir() . '/wd-trial-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0777, true);
    }

    protected function tearDown(): void
    {
        DB::statement('DROP DATABASE IF EXISTS `' . $this->scratch . '`');
        foreach (glob($this->dir . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function buildTheServerWithBalances(): void
    {
        DB::statement('DROP DATABASE IF EXISTS `' . $this->scratch . '`');
        DB::statement('CREATE DATABASE `' . $this->scratch . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $s = '`' . $this->scratch . '`';
        $src = '`' . $this->source . '`';
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach (DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $row) {
            $table = (string) array_values((array) $row)[0];
            DB::statement("CREATE TABLE {$s}.`{$table}` LIKE {$src}.`{$table}`");
        }
        foreach (['migrations', 'admin_roles', 'admin_permissions', 'admin_menu', 'settings', 'configs', 'app_features', 'feature_panel_rows', 'permission_types'] as $table) {
            DB::statement("INSERT INTO {$s}.`{$table}` SELECT * FROM {$src}.`{$table}`");
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
        // what the wallet needs here is already installed on the server being trialled
        foreach (['wallet'] as $slug) {
            DB::statement("INSERT IGNORE INTO {$s}.app_features (name, slug, status, created_at, updated_at) VALUES (?, ?, 1, NOW(), NOW())", [$slug, $slug]);
        }

        config(['database.connections.wd' => array_merge(config('database.connections.' . config('database.default')), ['database' => $this->scratch])]);
        DB::purge('wd');
        $c = DB::connection('wd');
        $now = now()->toDateTimeString();
        // ids with gaps, so a renumbering cannot hide behind a contiguous run
        foreach ([[5, 101, '40.50', '2.00', '10.00'], [9, 102, '7.25', '0.00', '0.00'], [12, 103, '1000.00', '999.99', '0.01']] as [$id, $user, $balance, $cut, $pending]) {
            $c->table('users_wallets')->insert(['id' => $id, 'user_id' => $user, 'balance' => $balance, 'cut_amount' => $cut, 'pending_amount' => $pending, 'created_at' => $now, 'updated_at' => $now]);
            $c->table('wallet_logs')->insert(['id' => $id * 10, 'wallet_id' => $id, 'user_id' => $user, 'amount' => $balance, 'operation' => 'add', 'type' => 'user', 'before_amount' => '0.00', 'after_amount' => $balance, 'operation_key' => 'keep:' . $id, 'created_at' => $now, 'updated_at' => $now]);
        }
        $c->table('user_withdrawals')->insert(['id' => 77, 'user_id' => 101, 'amount' => '10.00', 'status' => 'pending', 'created_at' => $now, 'updated_at' => $now]);
        $c->table('usd_transfers')->insert(['id' => 31, 'user_id' => 101, 'user_type' => 0, 'value' => 5, 'created_at' => $now, 'updated_at' => $now]);
        $c->table('wallet_templates')->insert(['id' => 3, 'title' => json_encode(['en' => 'bank']), 'type' => 'bank', 'minimum' => '5.00', 'created_at' => $now, 'updated_at' => $now]);
        $c->table('wallet_fields')->insert(['id' => 8, 'wallet_template_id' => 3, 'title' => json_encode(['en' => 'iban']), 'type' => 'text', 'created_at' => $now, 'updated_at' => $now]);

        $statuses = json_decode((string) file_get_contents(base_path('modules_statuses.json')), true);
        foreach (array_keys($statuses) as $module) {
            $statuses[$module] = $module === self::MODULE;
        }
        file_put_contents($this->dir . '/modules_statuses.json', json_encode($statuses));
    }

    /** @return array{0:int,1:string} */
    private function runArtisan(array $args): array
    {
        $p = new Process(array_merge([PHP_BINARY, base_path('artisan')], $args), base_path(), [
            'DB_DATABASE' => $this->scratch,
            'APP_ENV' => 'testing',
            ...$this->childCacheEnv(),
            'MODULES_STATUSES_FILE' => $this->dir . '/modules_statuses.json',
        ], null, 600);
        $p->run();

        return [$p->getExitCode() ?? 1, (string) preg_replace('/^.*DEPRECATED.*$/m', '', $p->getOutput() . $p->getErrorOutput())];
    }

    /** every row of every dollar table and the next id each will hand out */
    private function snapshot(): array
    {
        $c = DB::connection('wd');
        $out = [];
        foreach (self::TABLES as $t) {
            $out[$t] = [
                'rows' => $c->table($t)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
                'next_id' => (int) $c->selectOne('SELECT AUTO_INCREMENT AS a FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [$this->scratch, $t])->a,
            ];
        }

        return $out;
    }

    /** what feature:install --apply does to the data: the module goes on and `migrate` runs (the installer itself is refused here by the unsigned / contract-failing payment_gateways it requires) */
    private function switchTheModule(bool $on): void
    {
        $statuses = json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true);
        $statuses[self::MODULE] = $on;
        file_put_contents($this->dir . '/modules_statuses.json', json_encode($statuses));
    }

    public function test_switching_the_module_on_over_existing_balances_touches_none_of_them(): void
    {
        $this->buildTheServerWithBalances();
        $this->switchTheModule(false);
        $before = $this->snapshot();

        $this->switchTheModule(true);
        [$code, $out] = $this->runArtisan(['migrate', '--force']);

        $this->assertSame(0, $code, $out);
        $this->assertSame($before, $this->snapshot(), 'migrating with the wallet on changed a dollar table');
    }

    /** the server of appgo-test: the add-on wallet_dollars installed and switched on, its switch row open, the wallet at its last add-on-era version */
    private function makeItAnAddOnEraServer(): void
    {
        $c = DB::connection('wd');
        // this release's own migration has not run on that server
        $c->table('migrations')->where('migration', '2026_11_10_100000_wallet_keeps_the_retired_dollar_switch_row')->delete();
        $c->statement('DROP TABLE IF EXISTS f_wallet__app_features_backup');
        $statuses = json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true);
        $statuses['WalletDollars'] = true;
        file_put_contents($this->dir . '/modules_statuses.json', json_encode($statuses));
        file_put_contents($this->dir . '/modules_statuses_versions.json', json_encode(['wallet' => '1.14.7', 'wallet_dollars' => '1.1.4']));
        foreach (['wallet', 'wallet_dollars'] as $slug) {
            $c->table('app_features')->updateOrInsert(['slug' => $slug], ['name' => $slug, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** @return array<string,mixed> */
    private function switches(): array
    {
        $c = DB::connection('wd');
        $backup = \Illuminate\Support\Facades\Schema::connection('wd')->hasTable('f_wallet__app_features_backup')
            ? $c->table('f_wallet__app_features_backup')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all()
            : null;

        return [
            'rows' => $c->table('app_features')->orderBy('slug')->get(['slug', 'status'])->map(fn ($r) => (array) $r)->all(),
            'statuses' => json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true)['WalletDollars'] ?? null,
            'backup' => $backup,
        ];
    }

    public function test_the_upgrade_of_a_server_that_had_the_add_on_closes_its_leftovers_and_leaves_every_balance(): void
    {
        $this->buildTheServerWithBalances();
        $this->switchTheModule(true);
        $this->makeItAnAddOnEraServer();
        $before = $this->snapshot();
        $switchesBefore = $this->switches();
        $this->assertSame(1, collect($switchesBefore['rows'])->firstWhere('slug', 'wallet_dollars')['status']);
        $this->assertTrue($switchesBefore['statuses']);

        // the dry run says what it would do and does none of it
        [$code, $out] = $this->runArtisan(['feature:upgrade', 'wallet']);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('would migrate  2026_11_10_100000_wallet_keeps_the_retired_dollar_switch_row', $out);
        $this->assertSame($switchesBefore, $this->switches(), 'the dry run changed a switch');
        $this->assertSame($before, $this->snapshot(), 'the dry run changed a dollar table');

        [$code, $out] = $this->runArtisan(['feature:upgrade', 'wallet', '--apply']);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('CloseTheRetiredDollarWalletSwitch', $out);

        $after = $this->switches();
        $this->assertSame(0, collect($after['rows'])->firstWhere('slug', 'wallet_dollars')['status'], 'the retired row is closed');
        $this->assertSame(1, collect($after['rows'])->firstWhere('slug', 'wallet')['status'], 'the wallet stays open');
        $this->assertCount(count($switchesBefore['rows']), $after['rows'], 'no row is deleted');
        $this->assertFalse($after['statuses'], 'the folder that is gone is switched off');
        $this->assertCount(1, $after['backup']);
        $this->assertSame(1, (int) $after['backup'][0]['status'], 'the backup holds the state it had');
        $this->assertSame(1, (int) $after['backup'][0]['closed_by_upgrade']);
        $this->assertSame($before, $this->snapshot(), 'the upgrade changed a dollar table');

        // once: a second run does nothing more and nothing is pending
        [$code, $out] = $this->runArtisan(['feature:upgrade', 'wallet', '--apply']);
        $this->assertSame(0, $code, $out);
        $this->assertStringNotContainsString('ran  Modules', $out);
        $this->assertSame($after, $this->switches());
        [, $out] = $this->runArtisan(['migrate', '--pretend', '--force']);
        $this->assertStringContainsString('Nothing to migrate', $out);
    }
}
