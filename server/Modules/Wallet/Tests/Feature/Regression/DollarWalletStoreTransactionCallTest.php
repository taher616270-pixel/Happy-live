<?php

namespace Modules\Wallet\Tests\Feature\Regression;

use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The payment gateways write the dollar line of a transfer through the dollar_wallet.store_transaction call (they no longer name
 * UserWalletService). Registered, the call must move the right user's wallet and write the ledger row; unregistered, the gateways'
 * default is "no line", so a registered call that wrote nothing would silently turn a transfer into free money for the receiver.
 */
class DollarWalletStoreTransactionCallTest extends TestCase
{
    use DatabaseTransactions;

    private function user(float $balance): int
    {
        $id = (int) DB::table('users')->insertGetId(['name' => 'dw', 'uid' => 'DW' . random_int(1000000, 9999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('users_wallets')->insert(['user_id' => $id, 'balance' => $balance, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    public function test_the_call_is_registered_by_the_dollar_wallet(): void
    {
        $this->assertSame('wallet', FeatureCalls::registered()['dollar_wallet.store_transaction'] ?? null);
    }

    public function test_a_cut_through_the_call_lowers_that_users_wallet_and_writes_one_signed_line(): void
    {
        $payer = $this->user(100);
        $other = $this->user(100);

        $answer = FeatureCalls::call('dollar_wallet.store_transaction', 'unanswered', $payer, 'cut', 30.5, 'user_transaction', 'transfer_to_user', ['receiver_id' => $other], 'charge_to_user');

        $this->assertNull($answer);
        $row = DB::table('users_wallets')->where('user_id', $payer)->first();
        $this->assertSame(30.5, (float) $row->cut_amount);
        $this->assertSame(100.0, (float) $row->balance);
        $log = DB::table('wallet_logs')->where('user_id', $payer)->get();
        $this->assertCount(1, $log);
        $this->assertSame('subtract', $log[0]->operation);
        $this->assertSame(-30.5, (float) $log[0]->amount);
        $this->assertSame('user_transaction', $log[0]->type);
        $this->assertSame(0, DB::table('wallet_logs')->where('user_id', $other)->count());
        $this->assertSame(0.0, (float) DB::table('users_wallets')->where('user_id', $other)->value('cut_amount'));
    }

    public function test_an_add_through_the_call_raises_that_users_balance(): void
    {
        $receiver = $this->user(5);

        FeatureCalls::call('dollar_wallet.store_transaction', null, $receiver, 'add', 12.25, 'user_transaction', null, null, 'charge');

        $this->assertSame(17.25, (float) DB::table('users_wallets')->where('user_id', $receiver)->value('balance'));
        $log = DB::table('wallet_logs')->where('user_id', $receiver)->first();
        $this->assertSame('add', $log->operation);
        $this->assertSame(12.25, (float) $log->amount);
    }

    public function test_a_cut_beyond_the_balance_throws_and_writes_nothing(): void
    {
        $payer = $this->user(10);

        try {
            FeatureCalls::call('dollar_wallet.store_transaction', null, $payer, 'cut', 10.01, 'user_transaction', null, null, 'charge');
            $this->fail('an uncovered cut must throw');
        } catch (\Exception $e) {
            $this->assertStringContainsString('Insufficient balance', $e->getMessage());
        }
        $this->assertSame(0, DB::table('wallet_logs')->where('user_id', $payer)->count());
        $this->assertSame(0.0, (float) DB::table('users_wallets')->where('user_id', $payer)->value('cut_amount'));
    }
}
