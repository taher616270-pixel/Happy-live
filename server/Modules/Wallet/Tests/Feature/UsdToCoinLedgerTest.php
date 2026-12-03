<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Wallet\Services\Ledger\CoinLedger;
use Modules\Wallet\Services\Ledger\IdempotencyKeyConflict;
use Modules\Wallet\Services\Ledger\UsdToCoinLedger;
use Tests\TestCase;

/**
 * L3e: dollars of a wallet converted into coins. One operation in usd, three legs that sum to zero: the payer -usd, the value of the coins (coins / N) on
 * `burn:usd_to_coin`, and the fee (what the percent of N keeps) as the realized revenue. A repeat of the reference writes nothing; a conversion that would
 * give more coins than the price says is refused.
 */
class UsdToCoinLedgerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['wallet.ledger_mode' => 'strict']);
        $this->payer = DB::table('users')->insertGetId(['name' => 'u2c-' . uniqid(), 'uid' => 'U2C' . random_int(1000000, 9999999), 'type_user' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('users_wallets')->insert(['user_id' => $this->payer, 'balance' => 5000, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    private int $payer;

    private function legs(string $txn)
    {
        return DB::table(CoinLedger::TABLE)->where('txn_id', $txn)->orderBy('leg_no')->get();
    }

    public function test_a_conversion_of_2000_dollars_at_90_percent_keeps_200_dollars_as_the_fee(): void
    {
        // N = 10,000, the percent of the price is 90%: 2,000$ give 18,000,000 coins worth 1,800$, the spread of 200$ is realized (example 3-c of the plan)
        $txn = UsdToCoinLedger::record('user', $this->payer, '2000', 18000000, '10000', 9000, 'self', 'host_convert', '501');

        $legs = $this->legs((string) $txn);
        $this->assertSame([-20000000, 18000000, 2000000], $legs->pluck('amount')->map(fn ($a) => (int) $a)->all());
        $this->assertSame(0, (int) $legs->sum('amount'));
        $this->assertSame(['usd', 'usd', 'usd'], $legs->pluck('unit')->all());
        $this->assertSame(['usd_to_coin'], $legs->pluck('class')->unique()->values()->all());
        $this->assertSame(['user', 'burn', 'feature'], $legs->pluck('account_kind')->all());
        $this->assertSame($this->payer, (int) $legs[0]->user_id);
        $this->assertSame('convert_fee', $legs[2]->account_ref);
        $this->assertSame(['host_convert', '501'], [$legs[0]->ref_type, $legs[0]->ref_id]);
        $this->assertSame(10.0, (float) $legs[0]->fee_percent);
    }

    public function test_the_coins_are_cut_down_and_the_fee_takes_the_remainder_so_the_legs_still_sum_to_zero(): void
    {
        // N = 7,000: 1.00$ at 100% gives 7,000 coins; 0.0003$ never gives a whole coin more than 2.1 -> 2 coins worth 0.000285714... cut down to 2 units
        $txn = UsdToCoinLedger::record('user', $this->payer, '1.0003', 7002, '7000', 10000, 'user', 'x', '1');

        $legs = $this->legs((string) $txn);
        $this->assertSame(0, (int) $legs->sum('amount'));
        $this->assertSame(-10003, (int) $legs[0]->amount);
        $this->assertSame(10002, (int) $legs[1]->amount);
        $this->assertSame(1, (int) $legs[2]->amount);
    }

    public function test_a_repeat_of_the_reference_returns_the_first_operation_and_writes_nothing(): void
    {
        $first = UsdToCoinLedger::record('user', $this->payer, '10', 90000, '10000', 9000, 'self', 'host_convert', '9');
        $before = DB::table(CoinLedger::TABLE)->count();

        $this->assertSame($first, UsdToCoinLedger::record('user', $this->payer, '10', 90000, '10000', 9000, 'self', 'host_convert', '9'));
        $this->assertSame($before, DB::table(CoinLedger::TABLE)->count());
        $this->expectException(IdempotencyKeyConflict::class);
        UsdToCoinLedger::record('user', $this->payer, '11', 99000, '10000', 9000, 'self', 'host_convert', '9');
    }

    public function test_the_same_reference_with_other_coins_or_another_destination_is_a_refusal_not_a_silent_replay(): void
    {
        UsdToCoinLedger::record('user', $this->payer, '10', 90000, '10000', 9000, 'self', 'host_convert', '8');
        $before = DB::table(CoinLedger::TABLE)->count();

        foreach ([[89999, 'self'], [90000, 'user']] as [$coins, $destination]) {
            try {
                UsdToCoinLedger::record('user', $this->payer, '10', $coins, '10000', 9000, $destination, 'host_convert', '8');
                $this->fail('a different conversion under the same reference was taken for a replay');
            } catch (IdempotencyKeyConflict) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame($before, DB::table(CoinLedger::TABLE)->count());
    }

    public function test_a_payer_without_a_dollar_wallet_is_refused(): void
    {
        $before = DB::table(CoinLedger::TABLE)->count();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('no dollar wallet');
        try {
            UsdToCoinLedger::record('user', 987654321, '10', 90000, '10000', 9000, 'self', 'host_convert', '10');
        } finally {
            $this->assertSame($before, DB::table(CoinLedger::TABLE)->count());
        }
    }

    public function test_in_shadow_a_bonus_is_logged_and_writes_nothing_the_caller_is_told_by_the_null(): void
    {
        config(['wallet.ledger_mode' => 'shadow']);
        Log::spy();
        $before = DB::table(CoinLedger::TABLE)->count();

        $this->assertNull(UsdToCoinLedger::record('user', $this->payer, '10', 100001, '10000', 10000, 'self', 'bonus', 'shadow1'));

        $this->assertSame($before, DB::table(CoinLedger::TABLE)->count());
        Log::shouldHaveReceived('error')->withArgs(fn (string $m) => str_contains($m, 'usd to coin ledger shadow write failed'))->once();
    }

    public function test_a_conversion_that_gives_more_coins_than_the_price_says_is_refused_and_writes_nothing(): void
    {
        $before = DB::table(CoinLedger::TABLE)->count();

        foreach ([['10', 100001, 10000, 10000], ['10', 90001, 10000, 9000]] as [$usd, $coins, $n, $bp]) {
            try {
                UsdToCoinLedger::record('user', $this->payer, $usd, $coins, (string) $n, $bp, 'self', 'bonus', (string) $coins);
                $this->fail('a bonus over the coin price was written');
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('never gives more coins', $e->getMessage());
            }
        }
        $this->assertSame($before, DB::table(CoinLedger::TABLE)->count());
    }

    public function test_an_agency_wallet_is_the_payer_by_its_own_account(): void
    {
        if (! Schema::hasTable('agency_wallets')) {
            $this->markTestSkipped('needs agency_wallets (the agencies feature is not installed here)');
        }
        DB::table('agency_wallets')->insert(['agency_id' => 31, 'balance' => 100, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $txn = UsdToCoinLedger::record('agency', 31, '5', 45000, '10000', 9000, 'user', 'host_agency_charge', '4');

        $legs = $this->legs((string) $txn);
        $this->assertSame(['agency', '31', null], [$legs[0]->account_kind, $legs[0]->account_ref, $legs[0]->user_id]);
        $this->assertSame(0, (int) $legs->sum('amount'));
    }

    public function test_in_shadow_a_failed_write_never_stops_the_conversion_but_strict_does(): void
    {
        config(['wallet.ledger_mode' => 'shadow']);
        $this->assertNull(UsdToCoinLedger::record('user', $this->payer, 'not a number', 1, '10000', 9000, 'self', 'x', '1'));

        config(['wallet.ledger_mode' => 'strict']);
        $this->expectException(\InvalidArgumentException::class);
        UsdToCoinLedger::record('user', $this->payer, 'not a number', 1, '10000', 9000, 'self', 'x', '2');
    }

    public function test_a_percent_over_the_whole_and_a_payer_of_no_known_kind_are_refused(): void
    {
        $before = DB::table(CoinLedger::TABLE)->count();

        foreach ([['user', 10001], ['user', 0], ['bd', 9000], ['', 9000]] as [$kind, $bp]) {
            try {
                UsdToCoinLedger::record($kind, $this->payer, '1', 9000, '10000', $bp, 'self', 'kinds', $kind . $bp);
                $this->fail("a conversion of kind '$kind' and percent $bp was written");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame($before, DB::table(CoinLedger::TABLE)->count());
    }

    public function test_a_conversion_worth_exactly_the_dollars_has_no_fee_leg(): void
    {
        // 100% of the price, a whole number of coins: nothing is kept, so two legs, still summing to zero
        $legs = $this->legs((string) UsdToCoinLedger::record('user', $this->payer, '1', 10000, '10000', 10000, 'self', 'nofee', '1'));

        $this->assertCount(2, $legs);
        $this->assertSame([-10000, 10000], $legs->pluck('amount')->map(fn ($a) => (int) $a)->all());
    }

    public function test_a_deadlock_is_thrown_in_shadow_too_the_caller_retries(): void
    {
        config(['wallet.ledger_mode' => 'shadow']);
        DB::beforeExecuting(function (string $query) {
            if (str_contains($query, CoinLedger::TABLE) && str_starts_with(strtolower(ltrim($query)), 'insert')) {
                throw new \Illuminate\Database\DeadlockException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found');
            }
        });

        try {
            $this->expectException(\Illuminate\Database\DeadlockException::class);
            UsdToCoinLedger::record('user', $this->payer, '1', 9000, '10000', 9000, 'self', 'dead', '1');
        } finally {
            DB::beforeExecuting(fn () => null);
        }
    }

    public function test_mode_off_writes_nothing(): void
    {
        config(['wallet.ledger_mode' => 'off']);
        $before = DB::table(CoinLedger::TABLE)->count();

        $this->assertNull(UsdToCoinLedger::record('user', $this->payer, '10', 90000, '10000', 9000, 'self', 'host_convert', '3'));
        $this->assertSame($before, DB::table(CoinLedger::TABLE)->count());
    }

    public function test_the_feature_call_is_the_door_other_features_use(): void
    {
        $txn = FeatureCalls::call('wallet.record_usd_to_coin', null, 'user', $this->payer, '1', 9000, '10000', 9000, 'self', 'via_call', '1');

        $this->assertSame(0, (int) $this->legs((string) $txn)->sum('amount'));
    }
}
