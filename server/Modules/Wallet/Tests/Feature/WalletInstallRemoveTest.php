<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * The wallet feature, through the REAL commands on a server that already has users, balances and a coin ledger (the pattern of
 * LevelsChargeInstallRemoveTest).
 *
 * A scratch database is cloned from the test database (every table, no switch row of the feature), the real artisan commands run
 * against it with the module switched off in a throw-away modules_statuses.json, and each promise is read back from that database:
 *
 *   feature:install wallet   a CLOSED switch row (the migration leaves it to the install), the module on; no table
 *   feature:remove wallet    the module off, the switch closed - the balance and the ledger are exactly as they were
 *   feature:install wallet   again: no new row, nothing dropped
 *
 * The shared test database is only read. The scratch database is dropped at the end.
 */
final class WalletInstallRemoveTest extends TestCase
{
    private const SLUG = 'wallet';

    private string $scratch;

    private string $dir;

    private string $source;

    protected function setUp(): void
    {
        parent::setUp();
        $this->source = (string) DB::connection()->getDatabaseName();
        $this->scratch = $this->source . '_wl';
        $this->dir = sys_get_temp_dir() . '/wallet-trial-' . bin2hex(random_bytes(4));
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

    private function buildTheServerBeforeTheFeature(): void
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
        foreach (['migrations' => "migration NOT LIKE '%open_the_wallet_switch_row%'", 'admin_roles' => '1=1', 'settings' => '1=1', 'configs' => '1=1', 'app_features' => "slug <> '" . self::SLUG . "'"] as $table => $where) {
            DB::statement("INSERT INTO {$s}.`{$table}` SELECT * FROM {$src}.`{$table}` WHERE {$where}");
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        config(['database.connections.wl' => array_merge(config('database.connections.' . config('database.default')), ['database' => $this->scratch])]);
        DB::purge('wl');
        // a server with the wallet switched off and nothing built on it: every module off (a feature other features require is
        // refused by feature:remove, which is the guard working, not what this test is about)
        file_put_contents($this->dir . '/modules_statuses.json', json_encode(array_map(
            fn ($on): bool => false,
            json_decode((string) file_get_contents(base_path('modules_statuses.json')), true)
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
            // its own providers manifest: the child boots with every module off, and the manifest (bootstrap/cache/modules.php, next to the services cache) is
            // shared by every process of this checkout: written by the child, it would boot the next test without the wallet (decrementUserCoins undefined); Laravel prefixes a path without a leading slash with base_path, so the drive letter is dropped
            'APP_SERVICES_CACHE' => (string) preg_replace('#^[A-Za-z]:#', '', str_replace(chr(92), '/', $this->dir)) . '/services.php',
        ], null, 300);
        $p->run();

        return [$p->getExitCode() ?? 1, (string) preg_replace('/^.*DEPRECATED.*$/m', '', $p->getOutput() . $p->getErrorOutput())];
    }

    private function moduleOn(): bool
    {
        return (bool) json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true)['Wallet'];
    }

    private function footprint(): array
    {
        $c = DB::connection('wl');

        return [
            'migrations' => $c->table('migrations')->count(),
            'switch_rows' => $c->table('app_features')->where('slug', self::SLUG)->count(),
            'tables' => count($c->select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")),
            'ledger' => $c->table('user_coin_logs')->count(),
        ];
    }

    public function test_install_open_remove_and_install_again_leave_the_balance_and_the_ledger_alone(): void
    {
        $this->buildTheServerBeforeTheFeature();
        $c = DB::connection('wl');
        $user = $c->table('users')->insertGetId(['name' => 'wl', 'uid' => bin2hex(random_bytes(8)), 'coin_balance' => 777]);
        $c->table('user_coin_logs')->insert(['user_id' => $user, 'type' => 'app_charge', 'sub_type' => 'wl', 'amount' => 777, 'amount_before' => 0, 'from_date' => now(), 'to_date' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $before = $this->footprint();
        $this->assertSame(0, $before['switch_rows']);
        $this->assertFalse($this->moduleOn());

        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG]);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('will be created CLOSED', $out);
        $this->assertSame($before, $this->footprint(), 'a dry-run creates nothing');

        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $installed = $this->footprint();
        $this->assertSame($before['migrations'] + 1, $installed['migrations'], 'the feature owns one migration (the switch row, which the install itself leaves to feature:install)');
        $this->assertSame(1, $installed['switch_rows']);
        $this->assertSame($before['tables'], $installed['tables'], 'the feature has no table');
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'), 'installed CLOSED, not opened by the migration');
        $this->assertTrue($this->moduleOn());

        [$code, $out] = $this->runArtisan(['feature:open', self::SLUG]);
        $this->assertSame(0, $code, $out);
        $this->assertSame(1, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'));

        [$code, $out] = $this->runArtisan(['feature:remove', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame($installed, $this->footprint(), 'the switch row and the ledger stay');
        $this->assertSame(777, (int) $c->table('users')->where('id', $user)->value('coin_balance'), 'the balance is where it was');
        $this->assertFalse($this->moduleOn());
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'), 'the switch is closed');

        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame($installed, $this->footprint(), 'a second install adds no row anywhere');
        $this->assertSame(777, (int) $c->table('users')->where('id', $user)->value('coin_balance'));
    }

    /**
     * The server as it is BEFORE the coin ledger and the coin price (the wallet at the version of int/final-srv): the migrations of 2026_11_12 are not
     * recorded, their tables and columns are not there, and the price is whatever `$heldPrice` says (null = the config row is absent: a new server).
     */
    private function makeTheNewMigrationsPending(?string $heldPrice): void
    {
        $c = DB::connection('wl');
        $c->statement('DROP TABLE IF EXISTS `f_wallet__coin_ledger`');
        $c->statement('DROP TABLE IF EXISTS `f_wallet__coin_rate_history`');
        $c->table('migrations')->where('migration', 'like', '2026_11_12_%')->delete();
        foreach (['rate_n', 'fee_percent'] as $column) {
            if (\Illuminate\Support\Facades\Schema::connection('wl')->hasColumn('charges', $column)) {
                $c->statement("ALTER TABLE `charges` DROP COLUMN `{$column}`");
            }
        }
        $c->table('configs')->where('name', 'one_usd_value_in_coins')->delete();
        if ($heldPrice !== null) {
            $c->table('configs')->insert(['name' => 'one_usd_value_in_coins', 'value' => $heldPrice, 'created_at' => now(), 'updated_at' => now()]);
        }
        // the old dollar-to-coin prices of that server (the salary withdrawal seeds them at 10,000 where it is installed): below the price it holds, as a server that never
        // gave a conversion more than the price does, or the migration that turns them into percents refuses by design (more coins per dollar than the price is a bonus)
        $price = is_numeric($heldPrice) && (int) $heldPrice >= 1 ? (int) $heldPrice : 10000;
        foreach (['withdrawal_rate_user_to_self', 'withdrawal_rate_user_to_user', 'withdrawal_rate_user_to_agent'] as $old) {
            if ($c->table('settings')->where('key', $old)->exists()) {
                $c->table('settings')->where('key', $old)->update(['value' => (string) intdiv($price * 9, 10)]);
            }
        }
    }

    public function test_the_real_install_creates_the_ledger_and_the_price_history_passes_every_guard_and_seeds_a_new_server_with_ten_thousand(): void
    {
        $this->buildTheServerBeforeTheFeature();
        $this->makeTheNewMigrationsPending(null);
        $c = DB::connection('wl');

        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG]);
        $this->assertSame(0, $code, 'the dry run (the guards: raw CREATE, destructive, writes on other tables) must pass: ' . $out);
        $this->assertStringNotContainsString('destructive migration', $out);
        $this->assertFalse(\Illuminate\Support\Facades\Schema::connection('wl')->hasTable('f_wallet__coin_ledger'), 'a dry run creates nothing');

        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        foreach (['f_wallet__coin_ledger', 'f_wallet__coin_rate_history'] as $table) {
            $this->assertTrue(\Illuminate\Support\Facades\Schema::connection('wl')->hasTable($table), $table);
            $this->assertSame(2, $c->table('information_schema.TRIGGERS')->where('TRIGGER_SCHEMA', $this->scratch)->where('EVENT_OBJECT_TABLE', $table)->count(), "{$table}: its two triggers (never updated, never deleted)");
        }
        $this->assertSame(10000, (int) $c->table('f_wallet__coin_rate_history')->value('rate'), 'a server with no price is seeded with 10,000');
        $this->assertSame('10000', (string) $c->table('configs')->where('name', 'one_usd_value_in_coins')->value('value'));
        $this->assertTrue(\Illuminate\Support\Facades\Schema::connection('wl')->hasColumn('charges', 'rate_n'));
        $recorded = $c->table('migrations')->where('migration', 'like', '2026_11_12_%')->count();
        $this->assertSame(count(glob(base_path('Modules/Wallet/Database/Migrations/2026_11_12_*.php'))), $recorded, 'every migration of 2026-11-12 is recorded');

        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame(1, $c->table('f_wallet__coin_rate_history')->count(), 'a second install seeds nothing again');
    }

    public function test_a_server_that_held_a_price_keeps_it_through_the_real_install(): void
    {
        $this->buildTheServerBeforeTheFeature();
        $this->makeTheNewMigrationsPending('7000');
        $c = DB::connection('wl');

        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG, '--apply', '--force']);

        $this->assertSame(0, $code, $out);
        $this->assertSame(7000, (int) $c->table('f_wallet__coin_rate_history')->value('rate'));
        $this->assertSame('7000', (string) $c->table('configs')->where('name', 'one_usd_value_in_coins')->value('value'));
    }

    public function test_a_held_price_that_is_no_price_stops_the_real_install_and_is_not_replaced(): void
    {
        $this->buildTheServerBeforeTheFeature();
        $this->makeTheNewMigrationsPending('10');
        $c = DB::connection('wl');

        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG, '--apply', '--force']);

        $this->assertNotSame(0, $code, 'the install stops: a person decides the price');
        $this->assertStringContainsString("configs.one_usd_value_in_coins holds '10'", $out);
        $this->assertSame(0, $c->table('f_wallet__coin_rate_history')->count(), 'nothing was seeded');
        $this->assertSame('10', (string) $c->table('configs')->where('name', 'one_usd_value_in_coins')->value('value'), 'the held value is untouched');
    }
}
