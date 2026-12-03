<?php

namespace Modules\Wallet\Tests\Feature\Migrations;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * A server (or a test database) built before the rename still has users.coins where the code reads users.coin_balance. The wallet's
 * rename step moves the column with every value, runs again as a no-op, and leaves a table that has both names alone.
 * The ALTERs commit by themselves, so no DatabaseTransactions: setUp puts the old shape in, tearDown puts the real one back.
 */
class UsersCoinsRenameToCoinBalanceTest extends TestCase
{
    private const FILE = 'Modules/Wallet/Database/Migrations/2026_10_31_100000_rename_users_coins_to_coin_balance.php';

    private ?int $id = null;

    /** the column exactly as this database has it (type, null, default, comment): tearDown puts back this, not a guess */
    private ?string $definition = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasColumn('users', 'coin_balance')) {
            $this->markTestSkipped('needs the wallet column on MySQL');
        }
        if (Schema::hasColumn('users', 'coins')) {
            $this->markTestSkipped('users already has a coins column (the agency feature owns that name in an old shape)');
        }
        $create = (array) DB::selectOne('SHOW CREATE TABLE `users`');
        if (preg_match('/^\s*`coin_balance` (.+?),?$/m', (string) array_values($create)[1], $m) === 1) {
            $this->definition = $m[1];
        }
        DB::statement('ALTER TABLE `users` CHANGE `coin_balance` `coins` ' . ($this->definition ?? 'bigint(20) DEFAULT 0'));
        $this->id = DB::table('users')->insertGetId(['name' => 'rn-' . uniqid(), 'uid' => 'RN' . random_int(100000, 999999), 'coins' => 777, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        if ($this->id) {
            DB::table('users')->where('id', $this->id)->delete();
        }
        if (Schema::hasColumn('users', 'coins') && ! Schema::hasColumn('users', 'coin_balance')) {
            DB::statement('ALTER TABLE `users` CHANGE `coins` `coin_balance` ' . ($this->definition ?? 'bigint(20) DEFAULT 0'));
        } elseif (Schema::hasColumn('users', 'coins') && Schema::hasColumn('users', 'coin_balance')) {
            DB::statement('ALTER TABLE `users` DROP COLUMN `coins`');
        }
        if ($this->definition !== null && Schema::hasColumn('users', 'coin_balance')) {
            DB::statement('ALTER TABLE `users` MODIFY `coin_balance` ' . $this->definition);
        }
        parent::tearDown();
    }

    private function migrate(): void
    {
        (require base_path(self::FILE))->up();
    }

    public function test_the_old_column_becomes_coin_balance_with_its_values(): void
    {
        $this->migrate();

        $this->assertFalse(Schema::hasColumn('users', 'coins'));
        $this->assertTrue(Schema::hasColumn('users', 'coin_balance'));
        $this->assertSame(777, (int) DB::table('users')->where('id', $this->id)->value('coin_balance'));
        $type = DB::selectOne("SELECT COLUMN_TYPE t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'coin_balance'")->t;
        $this->assertStringStartsWith('bigint', $type);
    }

    public function test_it_runs_twice_without_harm(): void
    {
        $this->migrate();
        $this->migrate();

        $this->assertSame(777, (int) DB::table('users')->where('id', $this->id)->value('coin_balance'));
    }

    public function test_a_table_with_both_names_is_left_alone(): void
    {
        DB::statement('ALTER TABLE `users` ADD COLUMN `coin_balance` bigint(20) DEFAULT 0');

        $this->migrate();

        $this->assertTrue(Schema::hasColumn('users', 'coins'), 'the old column was touched');
        $this->assertSame(777, (int) DB::table('users')->where('id', $this->id)->value('coins'));
        $this->assertSame(0, (int) DB::table('users')->where('id', $this->id)->value('coin_balance'));
    }

    public function test_the_wallet_columns_step_leaves_the_old_column_for_this_rename(): void
    {
        $other = require base_path('Modules/Wallet/Database/Migrations/2022_11_18_030160_add_the_wallet_columns_to_users.php');
        $other->up();

        $this->assertFalse(Schema::hasColumn('users', 'coin_balance'), 'the columns step added an empty coin_balance beside coins');

        $this->migrate();
        $this->assertSame(777, (int) DB::table('users')->where('id', $this->id)->value('coin_balance'));
    }
}
