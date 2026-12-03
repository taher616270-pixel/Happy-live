<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use App\Contracts\CoinRate as CoinRatePort;
use App\Models\User;
use App\Support\NullPorts\NullCoinRate;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Services\Ledger\AccountForfeit;
use Modules\Wallet\Services\Ledger\AdminBalanceAdjustment;
use Modules\Wallet\Services\Ledger\CoinLedger;
use Modules\Wallet\Support\CoinRate;
use Modules\Wallet\Tests\Support\NewGiftFlag;
use Tests\TestCase;

/**
 * L3h: a deleted account keeps every balance through its restore period and comes back whole; after it, the coins, the user diamonds and the dollar
 * wallet are each given up to the ledger as burn_forfeit before the account is removed, once.
 */
class AccountForfeitTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        (new CoinRate())->change(10000, '10000', 1);
        DB::table('settings')->where('key', 'account_restore_days')->delete();
        Cache::flush();
    }

    private function account(int $daysAgo, int $coins = 5000, int $diamonds = 20000, string $dollars = '3.50'): int
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'fo-' . uniqid(), 'uid' => 'FO' . random_int(1000000, 9999999), 'coin_balance' => $coins, 'exchange_diamonds' => $diamonds,
            ...NewGiftFlag::zero(), 'deleted_at' => now()->subDays($daysAgo), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('users_wallets')->insert(['user_id' => $id, 'balance' => $dollars, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function legs(int $userId)
    {
        $txns = DB::table(CoinLedger::TABLE)->where('user_id', $userId)->where('class', 'burn_forfeit')->pluck('txn_id');

        return DB::table(CoinLedger::TABLE)->whereIn('txn_id', $txns)->orderBy('id')->get();
    }

    /** what already left the pot (cut_amount) is not the app's profit: the give-up is balance - cut_amount, as the reconciliation counts the pot */
    public function test_the_dollars_given_up_are_the_balance_less_what_was_paid_out_and_the_hold_goes_with_them(): void
    {
        $id = $this->account(10, 0, 0, '100.00');
        DB::table('users_wallets')->where('user_id', $id)->update(['cut_amount' => 40, 'pending_amount' => 25]);

        $given = AccountForfeit::forfeit($id);

        $this->assertSame('60.00', $given['dollars'], '100 held, 40 already paid out: 60 is the profit');
        $wallet = DB::table('users_wallets')->where('user_id', $id)->first();
        $this->assertSame([40.0, 40.0, 0.0], [(float) $wallet->balance, (float) $wallet->cut_amount, (float) $wallet->pending_amount], 'the pot is what was paid out, and no hold is left');
        $leg = DB::table(CoinLedger::TABLE)->where('user_id', $id)->where('reason', 'account_deleted_dollars')->first();
        $this->assertSame(-600000, (int) $leg->amount, 'the ledger line is 60.0000, not 100');
    }

    /** a pot BELOW what was paid out (balance 10, cut 40) with an orphan hold: the hold goes, the balance is never raised to the cut (it was 30 dollars from nothing, with no ledger line) */
    public function test_an_orphan_hold_on_a_pot_below_its_cut_never_raises_the_balance(): void
    {
        $id = $this->account(10, 0, 0, '10.00');
        DB::table('users_wallets')->where('user_id', $id)->update(['cut_amount' => 40, 'pending_amount' => 5]);

        $given = AccountForfeit::forfeit($id);

        $this->assertSame('0.00', $given['dollars']);
        $wallet = DB::table('users_wallets')->where('user_id', $id)->first();
        $this->assertSame([10.0, 40.0, 0.0], [(float) $wallet->balance, (float) $wallet->cut_amount, (float) $wallet->pending_amount]);
        $this->assertSame(0, DB::table(CoinLedger::TABLE)->where('user_id', $id)->where('reason', 'account_deleted_dollars')->count());
    }

    /** the settler of the port answers every balance it gave up, dollars included (the port hands them to the caller) */
    public function test_the_settler_answers_a_row_for_each_balance_it_gave_up(): void
    {
        $id = $this->account(10, 700, 300, '12.50');

        $rows = AccountForfeit::settle($id);

        $this->assertSame([['coins', 'coins', 700], ['user_diamonds', 'diamonds', 300], ['dollars', 'usd', '12.50']], array_map(fn ($r) => [$r['kind'], $r['unit'], $r['amount']], $rows));
    }

    public function test_inside_the_old_restore_period_the_balances_are_given_up_too_and_a_restore_brings_zero(): void
    {
        $id = $this->account(59);

        $given = AccountForfeit::forfeit($id);
        User::onlyTrashed()->findOrFail($id)->restore();

        $this->assertSame(['coins' => 5000, 'diamonds' => 20000, 'dollars' => '3.50'], $given, 'the owner decision of 11-13: a restored account comes back with zero');
        $row = DB::table('users')->where('id', $id)->first();
        $this->assertNull($row->deleted_at);
        $this->assertSame([0, 0], [(int) $row->coin_balance, (int) $row->exchange_diamonds]);
        $this->assertEquals(0, (float) DB::table('users_wallets')->where('user_id', $id)->value('balance'));
        $this->assertCount(6, $this->legs($id));
    }

    public function test_on_day_61_the_three_balances_are_each_given_up_to_the_ledger_and_zeroed(): void
    {
        $id = $this->account(61);

        $given = AccountForfeit::forfeit($id);

        $this->assertSame(['coins' => 5000, 'diamonds' => 20000, 'dollars' => '3.50'], $given);
        $legs = $this->legs($id);
        $this->assertCount(6, $legs, 'three operations of two legs');
        foreach ($legs->groupBy('txn_id') as $txn) {
            $this->assertSame(0, (int) $txn->sum('amount'), 'each operation sums to zero inside its unit');
            $this->assertSame('burn_forfeit', $txn[0]->class);
        }
        $byReason = $legs->where('leg_no', 1)->keyBy('reason');
        $this->assertSame(['coin', -5000], [$byReason['account_deleted_coins']->unit, (int) $byReason['account_deleted_coins']->amount]);
        $this->assertSame(['usd', -20000], [$byReason['account_deleted_user_diamonds']->unit, (int) $byReason['account_deleted_user_diamonds']->amount], '20,000 diamonds at N=10,000 = 2.0000 USD');
        $this->assertSame(['usd', -35000], [$byReason['account_deleted_dollars']->unit, (int) $byReason['account_deleted_dollars']->amount], '3.50 USD = 35000 units of 0.0001');
        $this->assertEquals(10000, (float) $byReason['account_deleted_coins']->rate_n);
        $row = DB::table('users')->where('id', $id)->first();
        $this->assertSame([0, 0], [(int) $row->coin_balance, (int) $row->exchange_diamonds]);
        $this->assertEquals(0, (float) DB::table('users_wallets')->where('user_id', $id)->value('balance'));
        $this->assertSame(-20000, (int) DB::table('f_wallet__diamond_logs')->where('user_id', $id)->where('type', 'forfeit')->value('amount'));
    }

    public function test_a_second_run_writes_nothing_more(): void
    {
        $id = $this->account(61);

        AccountForfeit::forfeit($id);
        $again = AccountForfeit::forfeit($id);

        $this->assertSame(['coins' => 0, 'diamonds' => 0, 'dollars' => '0.00'], $again);
        $this->assertCount(6, $this->legs($id));
    }

    public function test_a_live_account_is_never_given_up(): void
    {
        $id = DB::table('users')->insertGetId(['name' => 'live', 'uid' => 'LV' . random_int(1000000, 9999999), 'coin_balance' => 10, ...NewGiftFlag::zero(), 'created_at' => now(), 'updated_at' => now()]);

        $this->expectException(\LogicException::class);
        try {
            AccountForfeit::forfeit($id);
        } finally {
            $this->assertSame(10, (int) DB::table('users')->where('id', $id)->value('coin_balance'));
        }
    }

    public function test_the_command_gives_up_then_removes_and_the_ledger_lines_outlive_the_account(): void
    {
        $old = $this->account(61);
        $young = $this->account(59);

        Artisan::call('users:delete-trashed-users');

        $this->assertNull(DB::table('users')->where('id', $old)->first(), 'the expired account is gone');
        $this->assertNotNull(DB::table('users')->where('id', $young)->first(), 'the account still inside its period stays');
        $this->assertCount(6, $this->legs($old), 'the lines of the removed account remain: the ledger has no cascade');
        $this->assertCount(0, $this->legs($young));
        $this->assertSame(5000, (int) DB::table('users')->where('id', $young)->value('coin_balance'));
    }

    public function test_when_the_balances_cannot_be_recorded_the_account_is_kept_with_its_balances(): void
    {
        $id = $this->account(61);
        app()->bind(CoinRatePort::class, NullCoinRate::class);

        Artisan::call('users:delete-trashed-users');

        $this->assertNotNull(DB::table('users')->where('id', $id)->first(), 'money is never removed without its record');
        $this->assertSame([5000, 20000], [(int) DB::table('users')->where('id', $id)->value('coin_balance'), (int) DB::table('users')->where('id', $id)->value('exchange_diamonds')]);
        $this->assertEquals(3.5, (float) DB::table('users_wallets')->where('user_id', $id)->value('balance'));
        $this->assertCount(0, $this->legs($id));
    }

    public function test_the_restore_period_is_the_panels_setting(): void
    {
        $id = $this->account(30);
        DB::table('settings')->insert(['key' => 'account_restore_days', 'value' => '10', 'created_at' => now(), 'updated_at' => now()]);
        Cache::flush();

        $this->assertSame(5000, AccountForfeit::forfeit($id)['coins'], '30 days is past a 10-day period');
    }

    public function test_when_the_feature_is_switched_off_no_account_is_removed_and_nothing_is_lost_until_it_is_switched_on(): void
    {
        $id = $this->account(61);
        \App\Models\AppFeature::updateOrCreate(['slug' => 'wallet'], ['name' => 'wallet', 'status' => 0]);
        \App\Support\FeatureSwitch::flush();

        try {
            Artisan::call('users:delete-trashed-users');
            $this->assertNotNull(DB::table('users')->where('id', $id)->first(), 'a closed wallet cannot record the give-up: the account stays');
            $this->assertSame([5000, 20000], [(int) DB::table('users')->where('id', $id)->value('coin_balance'), (int) DB::table('users')->where('id', $id)->value('exchange_diamonds')]);
            $this->assertEquals(3.5, (float) DB::table('users_wallets')->where('user_id', $id)->value('balance'));
            $this->assertCount(0, $this->legs($id));

            \App\Models\AppFeature::updateOrCreate(['slug' => 'wallet'], ['name' => 'wallet', 'status' => 1]);
            \App\Support\FeatureSwitch::flush();
            Artisan::call('users:delete-trashed-users');

            $this->assertNull(DB::table('users')->where('id', $id)->first(), 'switched on again: the give-up is recorded and the account goes');
            $this->assertCount(6, $this->legs($id));
        } finally {
            \App\Models\AppFeature::updateOrCreate(['slug' => 'wallet'], ['name' => 'wallet', 'status' => 1]);
            \App\Support\FeatureSwitch::flush();
        }
    }

    public function test_the_refusal_of_a_deleted_account_is_thrown_in_shadow_too(): void
    {
        $id = $this->account(10);
        config(['wallet.ledger_mode' => 'shadow']);

        try {
            AdminBalanceAdjustment::record($id, -700, 5000, 'ten characters reason', 1);
            $this->fail('a correction of a deleted account was let through in shadow');
        } catch (\Modules\Wallet\Services\Ledger\DeletedAccountRefused) {
            $this->assertSame(0, DB::table(CoinLedger::TABLE)->where('user_id', $id)->count());
        }
    }

    public function test_diamonds_are_valued_at_the_price_of_the_day_in_dollar_units(): void
    {
        (new CoinRate())->change(7000, '7000', 1);
        $id = $this->account(61, 0, 20000, '0.00');

        AccountForfeit::forfeit($id);

        $leg = DB::table(CoinLedger::TABLE)->where('user_id', $id)->where('reason', 'account_deleted_user_diamonds')->first();
        $this->assertSame(-28571, (int) $leg->amount, '20,000 diamonds at N=7000 = 2.857142 USD = 28571 units of 0.0001, not the 20000 of N=10,000');
        $this->assertEquals(7000, (float) $leg->rate_n);
    }

    public function test_the_ledger_refuses_an_admin_correction_on_a_deleted_account(): void
    {
        $id = $this->account(10);
        config(['wallet.ledger_mode' => 'strict']);

        try {
            AdminBalanceAdjustment::record($id, -5, 5000, 'ten characters reason', 1);
            $this->fail('a correction of a deleted account was recorded');
        } catch (\Modules\Wallet\Services\Ledger\DeletedAccountRefused) {
            $this->assertSame(0, DB::table(CoinLedger::TABLE)->where('user_id', $id)->count());
        }
    }
}
