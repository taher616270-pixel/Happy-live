<?php

namespace Modules\VoiceRooms\Tests\Feature\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * A clean install runs the wallet first and its drop of the company wallet history, then the rooms: the restore of the live tables builds the dropped table
 * again, with no owner. The follow-up migration removes it when it is empty and leaves it, with its rows, when it is not. Run in a throwaway database; its name starts with meow_restore_probe_, the only scratch name the test server's user may create.
 */
#[Group('needs:PaymentGateways')]
#[Group('needs:RoomTarget')]
#[Group('needs:Wallet')]
class RestoredTablesTheirOwnersRetiredTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;

    private const CONNECTION = 'restored_tables_retired_test';

    private const PARENTS = ['users', 'rooms', 'payment_withdraw_types', 'payment_withdraw_fields'];

    private string $reference;

    private string $scratch;

    private string $previousDefault;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('PaymentGateways', 'RoomTarget', 'Wallet');

        $this->previousDefault = config('database.default');
        $base = config('database.connections.' . $this->previousDefault);
        $this->reference = DB::getDatabaseName();
        $this->scratch = 'meow_restore_probe_retired_' . bin2hex(random_bytes(4));

        DB::statement('CREATE DATABASE `' . $this->scratch . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        foreach (self::PARENTS as $parent) {
            DB::statement('CREATE TABLE `' . $this->scratch . '`.`' . $parent . '` LIKE `' . $this->reference . '`.`' . $parent . '`');
        }

        config([
            'database.connections.' . self::CONNECTION => array_merge($base, ['database' => $this->scratch]),
            'database.default' => self::CONNECTION,
        ]);
    }

    protected function tearDown(): void
    {
        config(['database.default' => $this->previousDefault]);
        DB::purge(self::CONNECTION);
        DB::statement('DROP DATABASE IF EXISTS `' . $this->scratch . '`');

        parent::tearDown();
    }

    public function test_a_clean_install_in_that_order_leaves_no_orphan_history_table(): void
    {
        $table = $this->retiredWalletTable();

        $this->walletDrop()->up();
        $this->restore()->up();
        $this->assertTrue($this->exists($table), 'the restore builds it again after the drop: this is the fault the follow-up cures');

        $this->followUp()->up();

        $this->assertFalse($this->exists($table), 'the empty table nobody owns is dropped');
        $this->assertTrue($this->exists('room_targets'), 'a table whose owner still owns it is not touched');
    }

    public function test_a_table_that_holds_rows_is_left_alone_and_a_second_run_changes_nothing(): void
    {
        $table = $this->retiredWalletTable();

        $this->restore()->up();
        DB::table($table)->insert(['from_wallet' => 'a', 'to_wallet' => 'b', 'admin_id' => '1', 'amount' => 5, 'created_at' => now(), 'updated_at' => now()]);

        $this->followUp()->up();
        $this->followUp()->up();

        $this->assertTrue($this->exists($table));
        $this->assertSame(1, DB::table($table)->count());
    }

    public function test_the_game_sessions_table_is_dropped_when_empty_and_kept_with_its_rows(): void
    {
        // the games feature is not installed in the test, so the restore never builds it: the test builds it, as a host that still has it does
        $this->gameSessions();
        $this->followUp()->up();
        $this->assertFalse($this->exists('game_sessions'), 'empty: dropped');

        $this->gameSessions();
        DB::table('game_sessions')->insert(['game_id' => 'g', 'room_id' => 'r']);
        $this->followUp()->up();
        $this->assertTrue($this->exists('game_sessions'), 'with a row: left alone');
        $this->assertSame(1, DB::table('game_sessions')->count());
    }

    public function test_a_table_with_rows_does_not_stop_an_empty_one_after_it_from_going(): void
    {
        $this->restore()->up();
        DB::table($this->retiredWalletTable())->insert(['from_wallet' => 'a', 'to_wallet' => 'b', 'admin_id' => '1', 'amount' => 5, 'created_at' => now(), 'updated_at' => now()]);
        $this->gameSessions();

        $this->followUp()->up();

        $this->assertTrue($this->exists($this->retiredWalletTable()));
        $this->assertFalse($this->exists('game_sessions'), 'each table is judged on its own rows');
    }

    private function gameSessions(): void
    {
        if (Schema::hasTable('game_sessions')) {
            return; // the restore builds it while the games feature is on
        }

        Schema::create('game_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('game_id');
            $table->string('room_id');
        });
    }

    private function retiredWalletTable(): string
    {
        return $this->followUp()::RETIRED[0];
    }

    private function exists(string $table): bool
    {
        return DB::select('SHOW TABLES FROM `' . $this->scratch . '` LIKE ' . DB::connection()->getPdo()->quote($table)) !== [];
    }

    private function followUp(): Migration
    {
        return require base_path('Modules/VoiceRooms/Database/Migrations/2026_11_15_100000_drop_the_restored_tables_their_owners_retired.php');
    }

    private function restore(): Migration
    {
        return require base_path('Modules/VoiceRooms/Database/Migrations/2026_09_16_120000_restore_live_feature_tables.php');
    }

    private function walletDrop(): Migration
    {
        return require glob(base_path('Modules/Wallet/Database/Migrations/2026_11_14_200000_*.php'))[0];
    }
}
