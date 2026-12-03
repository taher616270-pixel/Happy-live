<?php

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Wallet\Database\UpgradeTasks\CloseTheRetiredDollarWalletSwitch;
use Tests\TestCase;

/**
 * The upgrade of a server that had the add-on wallet_dollars: its app_features row is copied to f_wallet__app_features_backup by the migration
 * 2026_11_10_100000 and closed (never deleted, never written over) by the upgrade task, only after the copy exists. The wallet's own row and the
 * dollar tables are never touched. The old migration 2026_10_30_100000 (the add-on's switch row) must not throw now the module folder is gone.
 */
final class RetiredDollarSwitchUpgradeTest extends TestCase
{
    use DatabaseTransactions;

    private const LONG_AGO = '2026-01-01 00:00:00';

    /** the switch file the task works on: a copy made for the test, never the install's own modules_statuses.json */
    private string $statusesFile = '';

    private mixed $statusesWas = null;

    private string $realStatusesBefore = '';

    protected function setUp(): void
    {
        parent::setUp();
        $real = base_path('modules_statuses.json');
        $this->realStatusesBefore = is_file($real) ? (string) hash_file('sha256', $real) : '';
        $this->statusesFile = sys_get_temp_dir() . '/wallet-statuses-' . bin2hex(random_bytes(4)) . '.json';
        file_put_contents($this->statusesFile, json_encode(['Wallet' => true, 'Chat' => false]));
        $this->statusesWas = config('modules.activators.file.statuses-file');
        config(['modules.activators.file.statuses-file' => $this->statusesFile]);
        if (! Schema::hasTable('f_wallet__app_features_backup') || ! Schema::hasTable('app_features')) {
            $this->markTestSkipped('the wallet migrations are not run here');
        }
        DB::table('f_wallet__app_features_backup')->where('slug', 'wallet_dollars')->delete();
        DB::table('app_features')->where('slug', 'wallet_dollars')->delete();
        DB::table('app_features')->updateOrInsert(['slug' => 'wallet'], ['name' => 'Wallet', 'status' => 1, 'created_at' => now(), 'updated_at' => self::LONG_AGO]);
    }

    protected function tearDown(): void
    {
        config(['modules.activators.file.statuses-file' => $this->statusesWas]);
        @unlink($this->statusesFile);
        $real = base_path('modules_statuses.json');
        $this->assertSame($this->realStatusesBefore, is_file($real) ? (string) hash_file('sha256', $real) : '', 'the test changed the real modules_statuses.json');
        parent::tearDown();
    }

    private function switchRow(int $status): void
    {
        DB::table('app_features')->insert(['name' => 'Wallet Dollars Feature', 'slug' => 'wallet_dollars', 'status' => $status, 'created_at' => self::LONG_AGO, 'updated_at' => self::LONG_AGO]);
    }

    private function runMigration(): void
    {
        (require base_path('Modules/Wallet/Database/Migrations/2026_11_10_100000_wallet_keeps_the_retired_dollar_switch_row.php'))->up();
    }

    private function row(): ?object
    {
        return DB::table('app_features')->where('slug', 'wallet_dollars')->first();
    }

    private function backup(): ?object
    {
        return DB::table('f_wallet__app_features_backup')->where('slug', 'wallet_dollars')->first();
    }

    public function test_an_open_row_is_copied_then_closed_once_and_the_copy_remembers_it_was_open(): void
    {
        $this->switchRow(1);
        $this->runMigration();

        $this->assertSame(1, (int) $this->backup()->status, 'the copy holds the state the row had');
        $this->assertSame(0, (int) $this->backup()->closed_by_upgrade);
        $this->assertSame(1, (int) $this->row()->status, 'the migration alone closes nothing');

        $this->assertSame(1, (new CloseTheRetiredDollarWalletSwitch())->run());
        $this->assertSame(0, (int) $this->row()->status);
        $this->assertSame(1, (int) $this->backup()->closed_by_upgrade);
        $this->assertSame(1, (int) $this->backup()->status, 'the copy still says it was open');
        $this->assertSame(1, DB::table('app_features')->where('slug', 'wallet_dollars')->count(), 'the row is closed, never deleted');

        $this->assertSame(0, (new CloseTheRetiredDollarWalletSwitch())->run(), 'a second run finds nothing to close');
    }

    public function test_a_row_the_owner_had_already_closed_is_copied_as_closed_and_not_written_over(): void
    {
        $this->switchRow(0);
        $this->runMigration();

        $this->assertSame(0, (int) $this->backup()->status, 'the copy says it was closed');

        $this->assertSame(0, (new CloseTheRetiredDollarWalletSwitch())->run());
        $this->assertSame(0, (int) $this->row()->status);
        $this->assertSame(self::LONG_AGO, (string) $this->row()->updated_at, 'the owner row was not written over');
        $this->assertSame(0, (int) $this->backup()->closed_by_upgrade, 'the upgrade did not close it: the owner did');
    }

    public function test_without_the_copy_nothing_is_closed(): void
    {
        $this->switchRow(1);

        $this->assertSame(0, (new CloseTheRetiredDollarWalletSwitch())->run());
        $this->assertSame(1, (int) $this->row()->status, 'a row that has no copy is left as it is');
        $this->assertNull($this->backup());
    }

    public function test_a_server_that_never_had_the_row_gets_no_copy_and_no_error(): void
    {
        $this->runMigration();

        $this->assertNull($this->backup());
        $this->assertSame(0, (new CloseTheRetiredDollarWalletSwitch())->run());
        $this->assertNull($this->row());
    }

    public function test_the_wallet_own_row_and_the_other_rows_are_never_touched(): void
    {
        $this->switchRow(1);
        $this->runMigration();
        $before = DB::table('app_features')->where('slug', '!=', 'wallet_dollars')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();

        (new CloseTheRetiredDollarWalletSwitch())->run();

        $this->assertSame($before, DB::table('app_features')->where('slug', '!=', 'wallet_dollars')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all());
        $this->assertSame(1, (int) DB::table('app_features')->where('slug', 'wallet')->value('status'));
    }

    public function test_the_entry_of_the_folder_that_is_gone_is_switched_off_and_no_other_entry_changes(): void
    {
        file_put_contents($this->statusesFile, json_encode(['Wallet' => true, 'WalletDollars' => true, 'Chat' => false]));

        $this->assertSame(1, (new CloseTheRetiredDollarWalletSwitch())->run());
        $this->assertSame(['Wallet' => true, 'WalletDollars' => false, 'Chat' => false], json_decode((string) file_get_contents($this->statusesFile), true));
        $this->assertSame(0, (new CloseTheRetiredDollarWalletSwitch())->run(), 'a second run changes nothing');
    }

    public function test_the_old_switch_row_migration_does_not_throw_now_the_module_folder_is_gone_and_adds_no_row(): void
    {
        $this->assertDirectoryDoesNotExist(base_path('Modules/WalletDollars'));

        (require base_path('Modules/Wallet/Database/Migrations/2026_10_30_100000_open_the_wallet_dollars_switch_row.php'))->up();

        $this->assertNull($this->row(), 'with no module there is no switch row to open');
    }
}
