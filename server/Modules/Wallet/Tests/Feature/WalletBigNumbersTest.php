<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Entities\UsdTransfer;
use Modules\Wallet\Services\Ledger\AdminBalanceAdjustment;
use Modules\Wallet\Services\Ledger\LedgerKey;
use Modules\Wallet\Services\Rewards\CoinsKind;
use Modules\Wallet\Tests\Support\NewGiftFlag;
use Tests\TestCase;

/**
 * Owner 11-16: every number of the wallet holds 100 billion and more (the standard is 9e15). The two 32-bit columns of the wallet
 * (users.points, usd_transfers.value) are bigint, a reward may pay up to one call's ceiling, the panel's column guard no longer
 * refuses `points` below a bigint, and the conversion example on the settings page counts in BigInt.
 */
class WalletBigNumbersTest extends TestCase
{
    use DatabaseTransactions;

    private const HUNDRED_BILLION = 100_000_000_000;

    private function type(string $table, string $column): string
    {
        return strtolower((string) DB::selectOne('SELECT DATA_TYPE t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $column])->t);
    }

    public function test_the_two_wallet_columns_are_bigint(): void
    {
        $this->assertSame('bigint', $this->type('users', 'points'));
        $this->assertSame('bigint', $this->type('usd_transfers', 'value'));
    }

    public function test_a_hundred_billion_points_are_saved_and_read_back(): void
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'wbn-' . uniqid(), 'uid' => 'WBN' . random_int(100000, 999999), 'points' => self::HUNDRED_BILLION, ...NewGiftFlag::zero(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertSame(self::HUNDRED_BILLION, (int) DB::table('users')->where('id', $id)->value('points'));

        DB::table('users')->where('id', $id)->update(['points' => LedgerKey::MAX_COINS_PER_CALL]);
        $this->assertSame(LedgerKey::MAX_COINS_PER_CALL, (int) DB::table('users')->where('id', $id)->value('points'));
    }

    public function test_a_hundred_billion_dollar_transfer_is_saved_and_read_back(): void
    {
        $row = UsdTransfer::query()->create(['user_id' => null, 'agency_id' => null, 'user_type' => 0, 'value' => self::HUNDRED_BILLION]);

        $this->assertSame(self::HUNDRED_BILLION, (int) UsdTransfer::query()->findOrFail($row->getKey())->value);
    }

    public function test_the_panel_does_not_refuse_points_below_a_bigint(): void
    {
        $this->assertFalse(AdminBalanceAdjustment::exceedsColumn('points', self::HUNDRED_BILLION));
        $this->assertArrayNotHasKey('points', AdminBalanceAdjustment::COLUMN_MAX);
        $this->assertFalse(AdminBalanceAdjustment::exceedsColumn('sub_charger_coins', self::HUNDRED_BILLION), 'payment_gateways made it bigint');
        // total_points is bigint since Tasks 1.7.1 (migration 2026_11_17_100000): 100 billion passes, and no column keeps a 32-bit guard
        $this->assertFalse(AdminBalanceAdjustment::exceedsColumn('total_points', self::HUNDRED_BILLION));
        $this->assertSame([], AdminBalanceAdjustment::COLUMN_MAX);
    }

    public function test_a_coins_reward_may_be_as_big_as_one_credit(): void
    {
        $this->assertSame(LedgerKey::MAX_COINS_PER_CALL, CoinsKind::MAX);
        $this->assertGreaterThan(1_000_000_000_000, CoinsKind::MAX);
    }

    public function test_the_conversion_example_counts_in_bigint(): void
    {
        $view = (string) file_get_contents(base_path('Modules/Wallet/Resources/views/settings/convert.blade.php'));

        $this->assertStringContainsString('BigInt(base)', $view);
        $this->assertStringNotContainsString('Math.floor(base *', $view, 'a float product loses digits past 2^53');
    }

    public function test_the_migration_widens_narrow_columns_and_a_second_run_does_nothing(): void
    {
        DB::statement('ALTER TABLE `usd_transfers` MODIFY COLUMN `value` INT NOT NULL DEFAULT 0');
        DB::statement("ALTER TABLE `users` MODIFY COLUMN `points` INT(10) UNSIGNED NULL DEFAULT 0 COMMENT 'غرفتي المفضلة'");
        $this->assertSame('int', $this->type('usd_transfers', 'value'));
        $this->assertSame('int', $this->type('users', 'points'));

        $migration = require base_path('Modules/Wallet/Database/Migrations/2026_11_16_100000_widen_points_and_usd_transfer_value_to_bigint.php');
        $migration->up();

        $this->assertSame('bigint', $this->type('usd_transfers', 'value'));
        $this->assertSame('bigint', $this->type('users', 'points'));
        $col = DB::selectOne("SELECT COLUMN_DEFAULT d, IS_NULLABLE n, COLUMN_TYPE ct FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'points'");
        $this->assertSame('0', (string) $col->d);
        $this->assertSame('YES', $col->n);
        $this->assertStringContainsString('unsigned', (string) $col->ct);

        $migration->up();
        $this->assertSame('bigint', $this->type('users', 'points'));
    }
}
