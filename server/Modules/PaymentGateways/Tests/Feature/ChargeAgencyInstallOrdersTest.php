<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * The charge agency keeps its rows in `agencies`, a table the agencies feature also builds. A scratch server (the test database's base
 * structure, none of the tables of the two features) is migrated with the REAL `php artisan migrate` in the three orders that can happen:
 * the gateways alone and then the agencies, the agencies and then the gateways, and both in one run. In every order the table ends with
 * the host columns AND the charge columns, a charge agency row written in between survives, and no migration stops.
 * The scratch database is dropped at the end; the shared test database is only read.
 */
final class ChargeAgencyInstallOrdersTest extends TestCase
{
    /** columns the two features add to a base table: a server that never had them has none (the test database ran both) */
    private const OWN_COLUMNS = [
        'users' => ['charge_status', 'total_charge_coins', 'sub_charger_coins', 'earnings_transfer_enabled', 'agency_id', 'today_days', 'monthly_days', 'total_days', 'appear_charger_agency', 'join_agency_date', 'exchange_diamonds'],
        'admin_users' => ['is_frozen_wallet'],
    ];

    private string $scratch;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->scratch = (string) DB::connection()->getDatabaseName() . '_ord';
        $this->dir = sys_get_temp_dir() . '/pg-orders-' . bin2hex(random_bytes(4));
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

    /** @return list<string> */
    private function migrationNames(string $module): array
    {
        return array_map(fn ($f) => basename($f, '.php'), glob(base_path("Modules/{$module}/Database/Migrations/*.php")) ?: []);
    }

    private function tablesOf(string $module): array
    {
        $m = json_decode((string) file_get_contents(base_path("Modules/{$module}/feature.json")), true);

        return array_values($m['slots']['data']['tables'] ?? []);
    }

    private function build(): void
    {
        $src = '`' . DB::connection()->getDatabaseName() . '`';
        $s = '`' . $this->scratch . '`';
        DB::statement('DROP DATABASE IF EXISTS ' . $s);
        DB::statement('CREATE DATABASE ' . $s . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $skip = array_merge($this->tablesOf('PaymentGateways'), $this->tablesOf('AgencyApp'), ['agencies', 'nowpayments_orders', 'agent_salary_requests', 'user_sallaries']);
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach (DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $row) {
            $table = (string) array_values((array) $row)[0];
            if (! in_array($table, $skip, true)) {
                DB::statement("CREATE TABLE {$s}.`{$table}` LIKE {$src}.`{$table}`");
            }
        }
        $mine = array_merge($this->migrationNames('PaymentGateways'), $this->migrationNames('AgencyApp'));
        $in = "'" . implode("','", $mine) . "'";
        DB::statement("INSERT INTO {$s}.`migrations` SELECT * FROM {$src}.`migrations` WHERE migration NOT IN ({$in})");
        foreach (self::OWN_COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                if (DB::getSchemaBuilder()->hasColumn($table, $column)) {
                    DB::statement("ALTER TABLE {$s}.`{$table}` DROP COLUMN `{$column}`");
                }
            }
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }

    private function statuses(bool $gateways, bool $agencies): string
    {
        $all = json_decode((string) file_get_contents(base_path('modules_statuses.json')), true);
        foreach ($all as $k => $_) {
            $all[$k] = false;
        }
        $all['Wallet'] = true;
        $all['PaymentGateways'] = $gateways;
        $all['AgencyApp'] = $agencies;
        foreach (['Wallet', 'Gifts', 'Profile', 'AnimatedMedia'] as $needed) {
            $all[$needed] = true;
        }
        $file = $this->dir . '/s' . (int) $gateways . (int) $agencies . '.json';
        file_put_contents($file, json_encode($all));

        return $file;
    }

    /** @return array{0:int,1:string} */
    private function migrate(string $statuses): array
    {
        $p = new Process([PHP_BINARY, base_path('artisan'), 'migrate', '--force', '--no-interaction'], base_path(), [
            'DB_DATABASE' => $this->scratch, 'APP_ENV' => 'testing', ...$this->childCacheEnv(), 'MODULES_STATUSES_FILE' => $statuses,
        ], null, 900);
        $p->setInput('');
        $p->run();

        return [$p->getExitCode() ?? 1, preg_replace('/^.*DEPRECATED.*$/m', '', $p->getOutput() . $p->getErrorOutput())];
    }

    private function columns(): array
    {
        return array_map(fn ($r) => $r->COLUMN_NAME, DB::select('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [$this->scratch, 'agencies']));
    }

    private function assertWholeTable(): void
    {
        $columns = $this->columns();
        foreach (['type', 'coins', 'app_owner_id', 'is_frozen', 'old_usd', 'bd_id', 'monthly_activity', 'admin_id'] as $c) {
            $this->assertContains($c, $columns, "agencies.{$c}");
        }
        $this->assertSame(1, (int) DB::selectOne('SELECT COUNT(*) c FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND INDEX_NAME = ?', [$this->scratch, 'agencies', 'uq_agencies_app_owner_id_type'])->c > 0 ? 1 : 0);
        $this->assertSame(0, (int) DB::selectOne('SELECT COUNT(*) c FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND INDEX_NAME = ?', [$this->scratch, 'agencies', 'uq_agencies_app_owner_id'])->c, 'the old owner-only unique index must not come back');
    }

    private function row(): void
    {
        DB::statement("INSERT INTO `{$this->scratch}`.agencies (type, name, app_owner_id, coins, created_at, updated_at) VALUES (2, 'kept', 777, 42, NOW(), NOW())");
    }

    private function assertRowKept(): void
    {
        $this->assertSame(1, (int) DB::selectOne("SELECT COUNT(*) c FROM `{$this->scratch}`.agencies")->c, 'no row was added or doubled');
        $r = DB::selectOne("SELECT type, coins FROM `{$this->scratch}`.agencies WHERE name = 'kept'");
        $this->assertNotNull($r, 'the charge agency row survived');
        $this->assertSame([2, 42], [(int) $r->type, (int) $r->coins]);
    }

    public function test_gateways_first_then_the_agencies_feature(): void
    {
        $this->build();
        [$code, $out] = $this->migrate($this->statuses(true, false));
        $this->assertSame(0, $code, $out);
        $this->assertContains('type', $this->columns());
        $this->assertNotContains('old_usd', $this->columns(), 'a host column is not the gateways to make');
        $this->row();

        [$code, $out] = $this->migrate($this->statuses(true, true));
        $this->assertSame(0, $code, $out);
        $this->assertWholeTable();
        $this->assertRowKept();
    }

    public function test_the_agencies_feature_first_then_the_gateways(): void
    {
        $this->build();
        [$code, $out] = $this->migrate($this->statuses(false, true));
        $this->assertSame(0, $code, $out);
        $this->row();

        [$code, $out] = $this->migrate($this->statuses(true, true));
        $this->assertSame(0, $code, $out);
        $this->assertWholeTable();
        $this->assertRowKept();
    }

    public function test_every_migration_the_gateways_record_as_applied_is_still_a_file_of_the_agencies_feature(): void
    {
        $source = (string) file_get_contents(base_path('Modules/PaymentGateways/Database/Migrations/2026_11_05_300000_payment_gateways_create_the_agencies_table_when_absent.php'));
        preg_match_all("/^\s+'(\d{4}_\d{2}_\d{2}_[^']+)',$/m", $source, $found);
        $this->assertCount(11, $found[1], 'the recorded names were read');
        foreach ($found[1] as $name) {
            $this->assertFileExists(base_path("Modules/AgencyApp/Database/Migrations/{$name}.php"), "the agencies feature renamed or removed {$name}");
        }
    }

    public function test_both_in_one_run(): void
    {
        $this->build();
        [$code, $out] = $this->migrate($this->statuses(true, true));
        $this->assertSame(0, $code, $out);
        $this->assertWholeTable();
    }
}
