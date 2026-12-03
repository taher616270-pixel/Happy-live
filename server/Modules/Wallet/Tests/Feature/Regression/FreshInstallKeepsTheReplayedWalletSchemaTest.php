<?php

namespace Modules\Wallet\Tests\Feature\Regression;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Wallet\Helpers\WalletHelper;
use Tests\TestCase;

/**
 * A server that installs wallet_dollars from nothing gets the schema the dollar code writes to.
 *
 * The base migrations that renamed wallet_logs.operation_uuid to operation_key and widened wallet_logs.operation are replayed
 * (BaseMigrationReplay) on a feature's own tables only, from a wrapper migration of the module whose tables they are. The six dollar
 * tables moved from the wallet to wallet_dollars, the wallet's wrappers stayed behind and scope to the wallet's tables, and the dollars
 * have no wrapper: a fresh install keeps the pre-rename column and the 3-value enum, and the first credit dies on an unknown column.
 */
class FreshInstallKeepsTheReplayedWalletSchemaTest extends TestCase
{
    use DatabaseTransactions;

    public function test_wallet_logs_has_the_renamed_idempotency_column_and_its_unique_index(): void
    {
        $this->assertTrue(Schema::hasColumn('wallet_logs', 'operation_key'), 'wallet_logs.operation_key is missing: the rename never ran on the dollar tables');
        $this->assertFalse(Schema::hasColumn('wallet_logs', 'operation_uuid'));
        $unique = collect(DB::select('SHOW INDEX FROM wallet_logs'))->where('Non_unique', 0)->pluck('Key_name')->unique()->all();
        $this->assertContains('wallet_logs_operation_key_type_unique', $unique);
    }

    public function test_the_operation_column_takes_the_values_the_ledger_writes(): void
    {
        $type = DB::selectOne("SELECT DATA_TYPE AS t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wallet_logs' AND COLUMN_NAME = 'operation'")->t;
        $this->assertSame('varchar', $type, "wallet_logs.operation is a {$type}: payout / withdrawal_pending / withdrawal_released do not fit it");
    }

    public function test_the_first_dollar_credit_lands_on_a_freshly_installed_server(): void
    {
        $id = DB::table('users')->insertGetId(['name' => 'fresh', 'uid' => 'FR' . random_int(1000000, 9999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);

        WalletHelper::addAllBalancesByDiffs($id, ['user_target_earning' => 5], null, null, 'user', null, 'fresh:credit:1');

        $this->assertSame('5.00', DB::table('users_wallets')->where('user_id', $id)->value('balance'));
        $this->assertSame(1, DB::table('wallet_logs')->where('user_id', $id)->count());
    }
}
