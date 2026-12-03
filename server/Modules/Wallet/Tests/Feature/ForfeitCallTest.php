<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Services\Ledger\AccountForfeit;
use Modules\Wallet\Services\Ledger\CoinLedger;
use Modules\Wallet\Services\Ledger\DollarReconciliation;
use Modules\Wallet\Services\Ledger\IdempotencyKeyConflict;
use Modules\Wallet\Support\CoinRate;
use Tests\TestCase;

/**
 * `wallet.record_forfeit` (user, unit, amount, reason, key): a balance of an account that is being deleted is written to the ledger as the app's profit (`burn_forfeit`).
 * The line is the amount exactly, per unit; the same thing twice is one line; a wrong unit, an amount that is zero, negative or not plain, a reason or a key of another
 * shape are refused; it runs inside the transaction of the deletion and a failure there takes everything with it.
 */
class ForfeitCallTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        (new CoinRate())->change(10000, '10000', 1);
    }

    private function user(): int
    {
        return (int) DB::table('users')->insertGetId(['name' => 'ff-' . uniqid(), 'uid' => 'FF' . random_int(1000000, 9999999), 'type_user' => 0, 'deleted_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function forfeit(int $user, mixed $unit, mixed $amount, string $thing = 'balance', mixed $key = null, mixed $usd = null): mixed
    {
        return FeatureCalls::call('wallet.record_forfeit', null, $user, $unit, $amount, 'account_deleted_' . $thing, $key ?? \Modules\Wallet\Services\Ledger\ForfeitCall::key($user, 'wallet', $thing), $usd);
    }

    /** @return list<object> */
    private function legs(string $txn): array
    {
        return DB::table(CoinLedger::TABLE)->where('txn_id', $txn)->orderBy('leg_no')->get()->all();
    }

    public function test_coins_are_written_as_the_amount_exactly_against_the_forfeit_account(): void
    {
        $user = $this->user();

        $txn = $this->forfeit($user, 'coins', 12345, 'agency_gold');

        [$mine, $app] = $this->legs((string) $txn);
        $this->assertSame(['coin', 'burn_forfeit', 'wallet', 'account_deleted_agency_gold', 'user', -12345, 0, \Modules\Wallet\Services\Ledger\ForfeitCall::key($user, 'wallet', 'agency_gold')], [$mine->unit, $mine->class, $mine->feature, $mine->reason, $mine->account_kind, (int) $mine->amount, (int) $mine->balance_after, $mine->idempotency_key]);
        $this->assertSame(['burn', 'forfeit', 12345, null], [$app->account_kind, $app->account_ref, (int) $app->amount, $app->idempotency_key]);
        $this->assertEquals(['unit' => 'coins', 'thing' => 'agency_gold', 'amount' => 12345, 'feature' => 'wallet'], json_decode((string) $mine->meta, true));
    }

    public function test_dollars_are_written_in_tenths_of_a_thousandth_of_a_dollar_exactly(): void
    {
        $user = $this->user();

        $txn = $this->forfeit($user, 'usd', '12.3456', 'dollars');

        [$mine, $app] = $this->legs((string) $txn);
        $this->assertSame(['usd', 'burn_forfeit', -123456, 123456], [$mine->unit, $mine->class, (int) $mine->amount, (int) $app->amount]);
        $this->assertSame(123456, (int) $mine->usd_value);
        $this->assertSame('12.3456', json_decode((string) $mine->meta, true)['amount']);
    }

    public function test_diamonds_of_a_feature_are_valued_by_the_feature_not_at_the_price_of_the_user_diamonds(): void
    {
        $user = $this->user();

        $txn = $this->forfeit($user, 'diamonds', 5000, 'host_diamonds', null, '0.2500');

        [$mine] = $this->legs((string) $txn);
        $this->assertSame(['usd', -2500, null, 2500], [$mine->unit, (int) $mine->amount, $mine->rate_n, (int) $mine->usd_value], 'the value the owner sent, not 5000 / 10000 = 0.5');
        $this->assertEquals(['unit' => 'diamonds', 'thing' => 'host_diamonds', 'feature' => 'wallet', 'amount' => 5000], json_decode((string) $mine->meta, true));
        $this->assertSame(-5000, (int) DB::table('f_wallet__diamond_logs')->where('user_id', $user)->where('type', 'forfeit')->value('amount'));
    }

    private function mismatchesOf(int $user): array
    {
        $rep = DollarReconciliation::report(1000);

        return array_values(array_filter($rep['mismatches'], fn ($m) => $m['kind'] === 'user' && $m['id'] === (string) $user));
    }

    public function test_the_dollar_value_of_diamonds_of_a_feature_sits_on_the_forfeit_diamonds_account_and_the_reconciliation_stays_clean(): void
    {
        $user = $this->user();

        $txn = $this->forfeit($user, 'diamonds', 5000, 'host_diamonds', null, '0.5');

        [$mine, $app] = $this->legs((string) $txn);
        $this->assertSame(['burn', 'forfeit_diamonds', -5000, 'burn', 'forfeit', 5000, $user], [$mine->account_kind, $mine->account_ref, (int) $mine->amount, $app->account_kind, $app->account_ref, (int) $app->amount, (int) $mine->user_id]);
        $this->assertSame([], $this->mismatchesOf($user), 'no leg of the user dollar account: the pots and the ledger agree');
        $this->assertSame(5000, (int) DB::table(CoinLedger::TABLE)->where('class', 'burn_forfeit')->where('unit', 'usd')->where('account_ref', 'forfeit')->where('user_id', null)->where('txn_id', $txn)->sum('amount'), 'the profit line carries the value');
        $this->assertSame($txn, $this->forfeit($user, 'diamonds', 5000, 'host_diamonds', null, '0.5'), 'the replay finds the same line');
    }

    public function test_the_wallet_own_user_diamonds_given_up_with_the_account_keep_the_reconciliation_clean(): void
    {
        $user = $this->user();
        DB::table('users')->where('id', $user)->update(['exchange_diamonds' => 20000]);

        AccountForfeit::forfeit($user);

        $this->assertSame(20000, abs((int) DB::table(CoinLedger::TABLE)->where('user_id', $user)->where('unit', 'usd')->where('leg_no', 1)->value('amount')));
        $this->assertSame([], $this->mismatchesOf($user));
    }

    public function test_a_key_that_is_not_the_one_of_the_caller_is_refused_and_nothing_is_written(): void
    {
        $user = $this->user();
        foreach ([\Modules\Wallet\Services\Ledger\ForfeitCall::key($user, 'wallet', 'other'), \Modules\Wallet\Services\Ledger\ForfeitCall::key($user + 1, 'wallet', 'gold'), \Modules\Wallet\Services\Ledger\ForfeitCall::key($user, 'fakef', 'gold'), \Modules\Wallet\Services\Ledger\ForfeitCall::key($user, 'wallet', 'gold', 99), 'forfeit:' . $user . ':wallet:gold', 'gold', null, 5] as $wrong) {
            try {
                FeatureCalls::call('wallet.record_forfeit', null, $user, 'coins', 70, 'account_deleted_gold', $wrong);
                $this->fail('a wrong key was accepted: ' . json_encode($wrong));
            } catch (\InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
        $this->assertSame(0, DB::table(CoinLedger::TABLE)->where('user_id', $user)->count());
        $this->assertNotNull(FeatureCalls::call('wallet.record_forfeit', null, $user, 'coins', 70, 'account_deleted_gold', \Modules\Wallet\Services\Ledger\ForfeitCall::key($user, 'wallet', 'gold')));
    }

    public function test_diamonds_with_no_value_from_the_owner_record_the_count_only(): void
    {
        $user = $this->user();
        $before = DB::table(CoinLedger::TABLE)->count();

        $this->assertNull($this->forfeit($user, 'diamonds', 5000, 'host_diamonds'), 'no value sent: no dollar leg, and the wallet does not price them');

        $this->assertSame($before, DB::table(CoinLedger::TABLE)->count());
        $this->assertSame(-5000, (int) DB::table('f_wallet__diamond_logs')->where('user_id', $user)->value('amount'));
        $this->assertNull($this->forfeit($user, 'diamonds', 5000, 'host_diamonds'), 'again: the same count, still one log line');
        $this->assertSame(1, DB::table('f_wallet__diamond_logs')->where('user_id', $user)->count());
        $this->expectException(IdempotencyKeyConflict::class);
        $this->forfeit($user, 'diamonds', 5001, 'host_diamonds');
    }

    public function test_a_repeat_of_diamonds_with_a_value_after_a_count_only_line_is_a_conflict(): void
    {
        $user = $this->user();
        $this->assertNull($this->forfeit($user, 'diamonds', 100, 'host_diamonds'));

        $this->expectException(IdempotencyKeyConflict::class);
        $this->forfeit($user, 'diamonds', 100, 'host_diamonds', null, '0.5');
    }

    public function test_a_count_of_diamonds_is_written_even_when_its_value_is_below_a_dollar_leg(): void
    {
        $user = $this->user();
        $before = DB::table(CoinLedger::TABLE)->count();

        $this->assertNotNull($this->forfeit($user, 'diamonds', 9, 'user_diamonds'), 'the wallet own diamonds at N=10000: 9 diamonds are 0.0009 dollar: a leg');
        $this->assertSame($before + 2, DB::table(CoinLedger::TABLE)->count());

        (new CoinRate())->change(100000, '100000', 1);
        $u2 = $this->user();
        $this->assertNull($this->forfeit($u2, 'diamonds', 9, 'user_diamonds'), '9 diamonds at the price of 100000 are worth less than 0.0001 dollar');
        $this->assertSame($before + 2, DB::table(CoinLedger::TABLE)->count(), 'no dollar leg');
        $this->assertSame(-9, (int) DB::table('f_wallet__diamond_logs')->where('user_id', $u2)->value('amount'), 'but the count is written');
    }

    public function test_the_same_thing_twice_is_one_line_and_another_amount_under_its_key_is_a_conflict(): void
    {
        $user = $this->user();
        $first = $this->forfeit($user, 'coins', 700, 'coins');
        $rows = DB::table(CoinLedger::TABLE)->where('user_id', $user)->count();

        $again = $this->forfeit($user, 'coins', 700, 'coins');

        $this->assertSame($first, $again, 'the first line answers');
        $this->assertSame($rows, DB::table(CoinLedger::TABLE)->where('user_id', $user)->count());
        $this->expectException(IdempotencyKeyConflict::class);
        $this->forfeit($user, 'coins', 701, 'coins');
    }

    public function test_the_same_thing_of_another_account_is_another_line(): void
    {
        $a = $this->user();
        $b = $this->user();

        $this->assertNotSame($this->forfeit($a, 'coins', 5, 'coins'), $this->forfeit($b, 'coins', 5, 'coins'));
    }

    /** @dataProvider refusals */
    public function test_what_is_not_plain_is_refused_and_writes_nothing(mixed $unit, mixed $amount, string $reason, ?string $key): void
    {
        $user = $this->user();
        $before = DB::table(CoinLedger::TABLE)->count();

        try {
            FeatureCalls::call('wallet.record_forfeit', null, $user, $unit, $amount, $reason, $key === null ? \Modules\Wallet\Services\Ledger\ForfeitCall::key($user, 'wallet', 'balance') : str_replace('{u}', (string) $user, $key));
            $this->fail('a give-up that is not plain was written');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame($before, DB::table(CoinLedger::TABLE)->count());
    }

    public static function refusals(): array
    {
        $good = 'account_deleted_balance';

        return [
            'a unit that is the old word' => ['coin', 5, $good, null],
            'a unit of capitals' => ['USD', '5', $good, null],
            'a unit that is nothing' => ['gold', 5, $good, null],
            'an empty unit' => ['', 5, $good, null],
            'zero coins' => ['coins', 0, $good, null],
            'negative coins' => ['coins', -5, $good, null],
            'coins as a float' => ['coins', 5.0, $good, null],
            'coins as text' => ['coins', '5', $good, null],
            'zero dollars' => ['usd', '0', $good, null],
            'zero dollars with places' => ['usd', '0.0000', $good, null],
            'negative dollars' => ['usd', '-1', $good, null],
            'dollars as a float' => ['usd', 1.5, $good, null],
            'dollars with five places' => ['usd', '1.00001', $good, null],
            'dollars that are a word' => ['usd', 'ten', $good, null],
            'negative diamonds' => ['diamonds', -1, $good, null],
            'a reason that is not of a deletion' => ['coins', 5, 'admin_reward', null],
            'a reason with capitals' => ['coins', 5, 'account_deleted_Balance', null],
            'a reason with nothing after' => ['coins', 5, 'account_deleted_', null],
            'a key of another user' => ['coins', 5, $good, 'forfeit:0:wallet:balance'],
            'a key of another thing' => ['coins', 5, $good, 'forfeit:{u}:wallet:other'],
            'a key with no user' => ['coins', 5, $good, 'forfeit:balance'],
            'no key' => ['coins', 5, $good, ''],
        ];
    }

    public function test_an_account_that_does_not_exist_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        FeatureCalls::call('wallet.record_forfeit', null, 999999999, 'coins', 5, 'account_deleted_balance', 'forfeit:999999999:balance');
    }

    public function test_a_failure_in_the_deletion_takes_the_lines_with_it(): void
    {
        $user = $this->user();
        $before = DB::table(CoinLedger::TABLE)->where('user_id', $user)->count();

        try {
            DB::transaction(function () use ($user) {
                $this->forfeit($user, 'coins', 50, 'coins');
                $this->forfeit($user, 'usd', '-1', 'dollars');
            });
            $this->fail('the second give-up was taken');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame($before, DB::table(CoinLedger::TABLE)->where('user_id', $user)->count(), 'the first line went with the failure of the deletion');
    }

    public function test_it_ignores_the_ledger_mode_a_give_up_is_always_written(): void
    {
        $user = $this->user();
        config(['wallet.ledger_mode' => 'off']);

        $txn = $this->forfeit($user, 'coins', 9, 'coins');

        $this->assertCount(2, $this->legs((string) $txn));
    }
}
