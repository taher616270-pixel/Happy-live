<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Wallet\Services\Ledger\CoinLedger;
use Modules\Wallet\Services\Ledger\DollarReconciliation;
use Modules\Wallet\Services\Ledger\UsdToCoinLedger;
use Modules\Wallet\Services\Ledger\WithdrawalLedger;
use Tests\TestCase;

/**
 * L3e: the pots against the ledger, account by account. The database may already hold rows, so a case looks for ITS accounts and compares the totals before and after.
 * A table that another feature owns (agency_wallets, bd_monthly_earnings) is created for the case that needs it when it is missing, and dropped after (a DDL commits,
 * so the transaction of the test is closed around it).
 */
class DollarReconciliationTest extends TestCase
{
    use DatabaseTransactions;

    /** @var list<string> */
    private array $made = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['wallet.ledger_mode' => 'strict']);
    }

    protected function tearDown(): void
    {
        if ($this->made !== []) {
            DB::rollBack();
            foreach ($this->made as $table) {
                Schema::dropIfExists($table);
            }
            DB::beginTransaction();
        }
        parent::tearDown();
    }

    /** the table exists for this case: created here when the server does not have it */
    private function table(string $name): void
    {
        if (Schema::hasTable($name)) {
            return;
        }
        DB::rollBack();
        Schema::create($name, function (Blueprint $t) use ($name) {
            $t->id();
            if ($name === 'agency_wallets') {
                $t->unsignedBigInteger('agency_id')->unique();
                $t->decimal('balance', 12, 2)->default(0);
                $t->decimal('cut_amount', 12, 2)->default(0);
                $t->decimal('pending_amount', 12, 2)->default(0);
            } else {
                $t->unsignedBigInteger('bd_id');
                $t->decimal('earning_usd', 20, 4)->default(0);
                $t->decimal('cut_amount', 20, 4)->default(0);
                $t->decimal('pending_amount', 20, 4)->default(0);
            }
            $t->timestamps();
        });
        DB::beginTransaction();
        $this->made[] = $name;
    }

    private function wallet(string $balance, string $cut = '0', string $pending = '0'): int
    {
        $id = DB::table('users')->insertGetId(['name' => 'rc-' . uniqid(), 'uid' => 'RC' . random_int(1000000, 9999999), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('users_wallets')->insert(['user_id' => $id, 'balance' => $balance, 'cut_amount' => $cut, 'pending_amount' => $pending, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    /** one usd operation of an account against the system, summing to zero */
    private function leg(string $kind, int|string $account, int $units, string $class = 'target_settle'): void
    {
        $txn = (string) Str::ulid();
        $common = ['txn_id' => $txn, 'unit' => 'usd', 'class' => $class, 'feature' => 'test', 'reason' => 'test', 'counterparty_kind' => 'mint', 'counterparty_ref' => 'test'];
        DB::table(CoinLedger::TABLE)->insert($common + ['leg_no' => 1, 'account_kind' => $kind, 'account_ref' => $kind === 'user' ? null : (string) $account, 'user_id' => $kind === 'user' ? $account : null, 'amount' => $units]);
        DB::table(CoinLedger::TABLE)->insert($common + ['leg_no' => 2, 'account_kind' => 'mint', 'account_ref' => 'test', 'user_id' => null, 'amount' => -$units]);
    }

    /** @return array<string, array{kind: string, id: string, pot: int, ledger: int, diff: int}> the mismatches by "kind:id" */
    private function mismatches(): array
    {
        $out = [];
        foreach (DollarReconciliation::report(PHP_INT_MAX)['mismatches'] as $m) {
            $out[$m['kind'] . ':' . $m['id']] = $m;
        }

        return $out;
    }

    public function test_a_user_whose_pot_equals_its_ledger_is_not_a_mismatch_and_the_hold_is_still_owed(): void
    {
        $before = DollarReconciliation::report();
        $user = $this->wallet('100.00', '20.00', '5.00');
        $this->leg('user', $user, 1000000);
        $this->leg('user', $user, -200000, 'withdraw_paid');

        $after = DollarReconciliation::report(PHP_INT_MAX);

        $this->assertArrayNotHasKey("user:$user", $this->mismatches());
        $this->assertSame($before['pots_total'] + 800000, $after['pots_total'], 'balance - cut: the held 5$ is still owed');
        $this->assertSame($before['ledger_total'] + 800000, $after['ledger_total']);
        $this->assertSame($before['difference'], $after['difference']);
    }

    public function test_two_opposite_errors_do_not_cancel_each_other(): void
    {
        $before = DollarReconciliation::report();
        $withoutLeg = $this->wallet('50.00');
        $withoutDollars = $this->wallet('0.00');
        $this->leg('user', $withoutDollars, 500000);

        $after = DollarReconciliation::report(PHP_INT_MAX);
        $m = $this->mismatches();

        $this->assertSame($before['difference'], $after['difference'], 'the totals agree: +50 and -50');
        $this->assertSame(500000, $m["user:$withoutLeg"]['diff']);
        $this->assertSame(-500000, $m["user:$withoutDollars"]['diff']);
        $this->assertSame($before['mismatch_count'] + 2, $after['mismatch_count']);
        $this->assertSame($before['mismatch_abs'] + 1000000, $after['mismatch_abs']);
        $this->assertFalse($after['clean']);
    }

    public function test_dollars_without_a_leg_are_a_positive_difference_and_a_leg_without_dollars_a_negative_one(): void
    {
        $before = DollarReconciliation::report();
        $this->wallet('50.00');
        $this->assertSame($before['difference'] + 500000, DollarReconciliation::report()['difference']);

        $user = $this->wallet('0.00');
        $this->leg('user', $user, 30000);
        $this->assertSame($before['difference'] + 500000 - 30000, DollarReconciliation::report()['difference']);
    }

    public function test_an_agency_wallet_is_a_pot_and_its_leg_is_a_ledger_account(): void
    {
        $this->table('agency_wallets');
        $agency = random_int(500000, 900000);
        DB::table('agency_wallets')->insert(['agency_id' => $agency, 'balance' => '30.00', 'cut_amount' => '10.00', 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $before = DollarReconciliation::report();

        $this->assertSame(['kind' => 'agency', 'id' => (string) $agency, 'pot' => 200000, 'ledger' => 0, 'diff' => 200000], $this->mismatches()["agency:$agency"]);

        $this->leg('agency', $agency, 200000);

        $this->assertArrayNotHasKey("agency:$agency", $this->mismatches());
        $this->assertSame(200000, DollarReconciliation::report()['ledger_total'] - $before['ledger_total'], 'the ledger sum counts the agency legs');
    }

    public function test_a_bd_is_a_pot_by_its_rows_never_below_zero_and_its_leg_is_a_ledger_account(): void
    {
        $this->table('bd_monthly_earnings');
        $bd = random_int(500000, 900000);
        DB::table('bd_monthly_earnings')->insert([
            ['bd_id' => $bd, 'earning_usd' => '10.0000', 'cut_amount' => '4.0000', 'pending_amount' => 0, 'month' => 1, 'year' => 2031, 'created_at' => now(), 'updated_at' => now()],
            ['bd_id' => $bd, 'earning_usd' => '3.0000', 'cut_amount' => '8.0000', 'pending_amount' => 0, 'month' => 1, 'year' => 2031, 'created_at' => now(), 'updated_at' => now()],
        ]);

        // 6 from the first row; the second row is spent past its earning and counts 0, it never takes from the first
        $this->assertSame(['kind' => 'bd', 'id' => (string) $bd, 'pot' => 60000, 'ledger' => 0, 'diff' => 60000], $this->mismatches()["bd:$bd"]);

        $this->leg('bd', $bd, 60000);

        $this->assertArrayNotHasKey("bd:$bd", $this->mismatches());
    }

    public function test_the_truncation_of_a_coin_withdrawal_is_the_rounding_gain_of_the_app_and_not_a_difference(): void
    {
        // N = 7,000: 12,345 coins are worth 1.763571...$ = 17,635 units; the payout is cut to the cent, 1.76$ = 17,600 units: 35 units stay with the app
        $before = DollarReconciliation::report();
        $user = $this->wallet('0.00');

        WithdrawalLedger::approved(990001, $user, 'gold_coin', true, '12345', '1.76', '0.04', '1.72', '7000', 1);

        $after = DollarReconciliation::report();
        $this->assertSame(35, $after['rounding_gain'] - $before['rounding_gain']);
        $this->assertSame(0, $after['rounding_loss'] - $before['rounding_loss']);
        $this->assertSame(1, $after['rounding_withdrawals'] - $before['rounding_withdrawals']);
        $this->assertSame($before['ledger_total'], $after['ledger_total'], 'the dollars of a coin withdrawal are paid at once, they never sit in a pot');
    }

    public function test_a_payout_above_what_the_coins_are_worth_is_refused_by_the_ledger_and_shown_as_a_loss_when_it_is_there_anyway(): void
    {
        $user = $this->wallet('0.00');
        $before = DollarReconciliation::report();

        // 100 coins at N = 7,000 are worth 0.0142$: a payout of 1.76$ is money from nowhere
        try {
            WithdrawalLedger::approved(990002, $user, 'gold_coin', true, '100', '1.76', '0.04', '1.72', '7000', 1);
            $this->fail('a payout above the worth of its coins was written');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('at most what its coins are worth', $e->getMessage());
        }
        $this->assertSame($before['rounding_withdrawals'], DollarReconciliation::report()['rounding_withdrawals']);

        // a row from before that rule: the coin leg of the withdrawal with the dollars it was paid
        $txn = (string) Str::ulid();
        $common = ['txn_id' => $txn, 'unit' => 'coin', 'class' => 'agency_coin_withdraw', 'feature' => 'withdrawal', 'reason' => 'agency_coin_withdraw', 'counterparty_kind' => 'burn', 'counterparty_ref' => 'withdrawal', 'rate_n' => '7000', 'usd_value' => 17600];
        DB::table(CoinLedger::TABLE)->insert($common + ['leg_no' => 1, 'account_kind' => 'user', 'account_ref' => null, 'user_id' => $user, 'amount' => -100]);
        DB::table(CoinLedger::TABLE)->insert($common + ['leg_no' => 2, 'account_kind' => 'burn', 'account_ref' => 'agency_withdraw', 'user_id' => null, 'amount' => 100]);

        $after = DollarReconciliation::report();
        $this->assertSame(17600 - 142, $after['rounding_loss'] - $before['rounding_loss'], 'the overpay is a loss by itself');
        $this->assertSame($before['rounding_gain'], $after['rounding_gain'], 'never netted against the gain');
    }

    public function test_a_conversion_whose_coins_never_arrived_or_arrived_as_another_number_is_listed(): void
    {
        $user = $this->wallet('0.00');
        UsdToCoinLedger::record('user', $user, '10', 90000, '10000', 9000, 'self', 'rc', 'tie' . $user);
        $key = 'usd_to_coin:user:rc:tie' . $user;
        $untied = fn () => collect(DollarReconciliation::report()['usd_to_coin_untied'])->firstWhere('ref', $key);

        $this->assertSame(['ref' => $key, 'coins' => 90000, 'arrived' => 0], $untied());

        $coinLeg = fn (int $coins) => DB::table(CoinLedger::TABLE)->insert([
            'txn_id' => (string) Str::ulid(), 'leg_no' => 1, 'unit' => 'coin', 'account_kind' => 'user', 'account_ref' => null, 'user_id' => $user, 'amount' => $coins, 'class' => 'mint_dollar',
            'feature' => 'test', 'reason' => 'test', 'counterparty_kind' => 'mint', 'counterparty_ref' => 'dollar', 'idempotency_key' => $key . ':coin',
        ]);
        $coinLeg(89999);
        $this->assertSame(['ref' => $key, 'coins' => 90000, 'arrived' => 89999], $untied());

        // a conversion whose coins arrived exactly is not listed
        UsdToCoinLedger::record('user', $user, '10', 90000, '10000', 9000, 'self', 'rc', 'ok' . $user);
        DB::table(CoinLedger::TABLE)->insert([
            'txn_id' => (string) Str::ulid(), 'leg_no' => 1, 'unit' => 'coin', 'account_kind' => 'user', 'account_ref' => null, 'user_id' => $user, 'amount' => 90000, 'class' => 'mint_dollar',
            'feature' => 'test', 'reason' => 'test', 'counterparty_kind' => 'mint', 'counterparty_ref' => 'dollar', 'idempotency_key' => 'usd_to_coin:user:rc:ok' . $user . ':coin',
        ]);
        $this->assertNull(collect(DollarReconciliation::report()['usd_to_coin_untied'])->firstWhere('ref', 'usd_to_coin:user:rc:ok' . $user));
    }

    public function test_the_exit_code_is_one_when_it_is_not_clean_with_and_without_json(): void
    {
        $this->wallet('12.34');

        $json = Artisan::call('wallet-ledger:reconcile-dollars', ['--json' => true]);
        $report = json_decode(Artisan::output(), true);
        $text = Artisan::call('wallet-ledger:reconcile-dollars');
        $printed = Artisan::output();

        $this->assertFalse($report['clean']);
        $this->assertSame(1, $json);
        $this->assertSame(1, $text);
        $this->assertStringContainsString('NOT CLEAN', $printed);
        $this->assertStringContainsString('Mismatched accounts:', $printed);
        $this->assertSame('12.3400', DollarReconciliation::usd(123400));
        $this->assertSame('-0.0035', DollarReconciliation::usd(-35));
    }

    public function test_clean_needs_all_three_the_totals_the_accounts_and_the_conversions(): void
    {
        $this->assertTrue(DollarReconciliation::isClean(100, 100, 0, []));
        $this->assertFalse(DollarReconciliation::isClean(100, 90, 0, []), 'the totals differ');
        $this->assertFalse(DollarReconciliation::isClean(100, 100, 2, []), 'accounts differ though the totals agree (+50 and -50)');
        $this->assertFalse(DollarReconciliation::isClean(100, 100, 0, [['ref' => 'x', 'coins' => 1, 'arrived' => 0]]), 'a conversion whose coins never arrived');
    }

    public function test_a_registered_kind_is_judged_by_what_it_says_it_holds_and_one_without_a_reader_is_all_mismatch(): void
    {
        \Modules\Wallet\Support\DollarPots::flush();
        \Modules\Wallet\Support\DollarPots::register('partner', fn (int $id) => true, 'qa', fn () => [4242 => 500000]);
        \Modules\Wallet\Support\DollarPots::register('blind', fn (int $id) => true, 'qa');
        $before = DollarReconciliation::report();

        $this->leg('partner', 4242, 500000);
        $this->leg('blind', 77, 30000);

        $after = DollarReconciliation::report(PHP_INT_MAX);
        $m = $this->mismatches();
        $this->assertSame(500000, $after['pots']['partner'] ?? 0, 'the pot of the kind is what its reader says');
        $this->assertArrayNotHasKey('partner:4242', $m, 'the partner holds 500$ and the ledger says 500$');
        $this->assertSame(['kind' => 'blind', 'id' => '77', 'pot' => 0, 'ledger' => 30000, 'diff' => -30000], $m['blind:77'], 'no reader: the ledger side shows');
        $this->assertSame($before['ledger_total'] + 530000, $after['ledger_total'], 'the ledger sum counts the registered kinds');
        \Modules\Wallet\Support\DollarPots::flush();
    }

    public function test_a_reader_that_throws_marks_its_kind_and_the_report_and_the_command_go_on(): void
    {
        \Modules\Wallet\Support\DollarPots::flush();
        \Modules\Wallet\Support\DollarPots::register('broken', fn (int $id) => true, 'qa', function () {
            throw new \RuntimeException('the pot of this feature is down');
        });
        \Modules\Wallet\Support\DollarPots::register('fine', fn (int $id) => true, 'qa', fn () => [9 => 20000]);
        $this->leg('broken', 31, 70000);
        $this->leg('fine', 9, 20000);

        $report = DollarReconciliation::report(PHP_INT_MAX);

        $this->assertSame(['broken'], array_keys($report['unreadable_kinds']), 'only the failing kind is marked');
        $this->assertStringContainsString('the pot of this feature is down', $report['unreadable_kinds']['broken']);
        $this->assertFalse($report['clean']);
        $m = $this->mismatches();
        $this->assertSame(-70000, $m['broken:31']['diff'], 'its ledger side shows as a mismatch');
        $this->assertArrayNotHasKey('fine:9', $m, 'the other kind is still compared');
        $this->assertSame(20000, $report['pots']['fine'], 'and still counted');

        $this->assertSame(1, Artisan::call('wallet-ledger:reconcile-dollars'), 'the command reports it, it does not die');
        $this->assertStringContainsString('broken', Artisan::output());
        \Modules\Wallet\Support\DollarPots::flush();
    }

    public function test_a_kind_whose_reader_failed_is_never_clean_whatever_the_numbers(): void
    {
        $this->assertTrue(DollarReconciliation::isClean(1, 1, 0, [], []));
        $this->assertFalse(DollarReconciliation::isClean(1, 1, 0, [], ['broken' => 'RuntimeException: x']));
    }
}
