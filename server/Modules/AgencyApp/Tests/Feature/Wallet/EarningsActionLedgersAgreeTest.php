<?php

namespace Modules\AgencyApp\Tests\Feature\Wallet;

use Modules\AgencyApp\Actions\EarningsAction;
use App\Models\Admin;
use Modules\AgencyApp\Entities\EarningPayoutTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

/**
 * voice-room/meow-live-backend#603 (Adam #599). EarningsAction wrote three ledgers from three different numbers:
 * an increment on a wallet that had paid nothing moved nothing in the wallet (adjustPaid clamps) yet wrote
 * user_target_earnings.cut_amount = -500 and a +500 payout row; select_type was never validated (none = increment,
 * 'zzz' = free text in transaction_type); "pay all" logged 0.0000 because the amount was read after the wallet was
 * emptied. Now: direction validated, amount a plain decimal from 0.01, the wallet locked first and the amount judged
 * on the locked row, a give-back larger than what was paid refused (never clamped), cut_amount never negative, and
 * the wallet, the monthly rows and the payout log written in one transaction with the figure that really moved.
 *
 * handle() is called directly (as the probes of the review did): the middleware layers are not under test here.
 */
class EarningsActionLedgersAgreeTest extends AgencyRegressionTestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $id = DB::table('admin_users')->insertGetId([
            'email' => 'i603_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'i603', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->app['auth']->forgetGuards();
        $actor = Admin::findOrFail($id);
        $this->actingAs($actor, 'admin');
        $this->app['auth']->shouldUse('admin');
        \Encore\Admin\Facades\Admin::guard()->setUser($actor);
    }

    private function userWith(float $balance, float $cut, array $monthly = []): User
    {
        $user = User::factory()->create();
        DB::table('users_wallets')->insert([
            'user_id' => $user->id, 'balance' => $balance, 'cut_amount' => $cut, 'pending_amount' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($monthly as $i => $rowCut) {
            DB::table('user_target_earnings')->insert([
                'user_id' => $user->id, 'hours' => '0 / 0', 'days' => '0 / 0', 'earning_usd' => 0, 'agency_earning_usd' => 0,
                'cut_amount' => $rowCut, 'month' => 1 + $i, 'year' => 2026, 'is_paid' => 0,
                'created_at' => now()->subDays(30 - $i), 'updated_at' => now(),
            ]);
        }

        return $user;
    }

    private function exec(array $params): array
    {
        $request = Request::create('/x', 'POST', $params);
        $this->app->instance('request', $request);
        $response = (new EarningsAction())->handle($request);
        $data = method_exists($response, 'send') ? $response->send()->getData(true) : [];

        return [$data['toastr']['type'] ?? 'none', $data];
    }

    /** @return array{wallet: array, monthly: list<float>, log: list<string>} everything the action can write */
    private function ledgers(int $userId): array
    {
        return [
            'wallet' => (array) DB::table('users_wallets')->where('user_id', $userId)->first(['balance', 'cut_amount', 'pending_amount']),
            'monthly' => DB::table('user_target_earnings')->where('user_id', $userId)->orderBy('id')->pluck('cut_amount')->map(fn ($v) => (float) $v)->all(),
            'log' => DB::table('earning_payout_transactions')->where('type', 0)->where('oid', $userId)->orderBy('id')
                ->get(['amount', 'transaction_type'])->map(fn ($r) => (float) $r->amount . '/' . $r->transaction_type)->all(),
        ];
    }

    private function pay(User $user, array $extra): array
    {
        return $this->exec(['id' => $user->id, 'type' => 'user'] + $extra);
    }

    // ---------------------------------------------------------------- Adam's probes

    public function test_an_increment_on_a_wallet_that_paid_nothing_is_refused_and_writes_nothing(): void
    {
        $user = $this->userWith(100, 0);
        $before = $this->ledgers($user->id);

        [$toast] = $this->pay($user, ['amount' => '500', 'select_type' => 'increment']);

        $this->assertSame('error', $toast);
        $this->assertSame($before, $this->ledgers($user->id), 'A1: a give-back that was never paid still wrote a ledger (cut -500 / log +500)');
    }

    /** @dataProvider badDirections */
    public function test_a_missing_or_unknown_direction_is_refused_and_writes_nothing($direction): void
    {
        $user = $this->userWith(100, 40, [40]);
        $before = $this->ledgers($user->id);
        $params = $direction === 'absent' ? ['amount' => '10'] : ['amount' => '10', 'select_type' => $direction];

        [$toast] = $this->pay($user, $params);

        $this->assertSame('error', $toast, json_encode($direction));
        $this->assertSame($before, $this->ledgers($user->id), 'A2/A3: a direction nobody validated moved money or wrote a log');
    }

    public static function badDirections(): array
    {
        return ['absent' => ['absent'], 'zzz' => ['zzz'], 'empty' => [''], 'case' => ['Decrement'], 'padded' => [' decrement'], 'array' => [['decrement']]];
    }

    public function test_pay_all_logs_the_amount_that_moved_not_zero(): void
    {
        $user = $this->userWith(100, 0);

        [$toast] = $this->pay($user, ['select_type' => 'decrement']);

        $this->assertSame('success', $toast);
        $ledgers = $this->ledgers($user->id);
        $this->assertEquals(100.0, $ledgers['wallet']['cut_amount']);
        $this->assertSame([100.0], $ledgers['monthly']);
        $this->assertSame(['-100/decrement'], $ledgers['log'], 'A4: the payout log lost the amount (0.0000)');
    }

    public function test_paying_all_when_nothing_is_due_is_refused_not_a_zero_row(): void
    {
        $user = $this->userWith(100, 100, [100]);
        $before = $this->ledgers($user->id);

        [$toast] = $this->pay($user, ['select_type' => 'decrement']);

        $this->assertSame('error', $toast);
        $this->assertSame($before, $this->ledgers($user->id));
    }

    /** @dataProvider badAmounts */
    public function test_a_malformed_amount_is_refused_and_writes_nothing($amount): void
    {
        $user = $this->userWith(100, 50, [50]);
        $before = $this->ledgers($user->id);

        foreach (['decrement', 'increment'] as $direction) {
            [$toast] = $this->pay($user, ['amount' => $amount, 'select_type' => $direction]);

            $this->assertSame('error', $toast, "{$direction} " . json_encode($amount));
        }
        $this->assertSame($before, $this->ledgers($user->id));
    }

    public static function badAmounts(): array
    {
        return ['negative' => ['-5'], 'zero' => ['0'], 'text' => ['abc'], 'exponent' => ['1e1'], 'space' => [' 5'], 'newline' => ["5\n"],
            'dust' => ['0.001'], 'three places' => ['5.001'], 'hex' => ['0x10'], 'array' => [['5']], 'sql' => ['5; DROP TABLE x']];
    }

    public function test_an_increment_needs_an_amount(): void
    {
        $user = $this->userWith(100, 50, [50]);

        [$toast] = $this->pay($user, ['select_type' => 'increment']);

        $this->assertSame('error', $toast, 'an empty increment was read as "the whole balance"');
    }

    // ---------------------------------------------------------------- the working paths keep the three ledgers equal

    public function test_a_payout_moves_the_wallet_the_monthly_row_and_the_log_by_the_same_amount(): void
    {
        $user = $this->userWith(100, 0);

        [$toast] = $this->pay($user, ['amount' => '30.50', 'select_type' => 'decrement']);

        $this->assertSame('success', $toast);
        $ledgers = $this->ledgers($user->id);
        $this->assertEquals(30.5, $ledgers['wallet']['cut_amount']);
        $this->assertSame([30.5], $ledgers['monthly']);
        $this->assertSame(['-30.5/decrement'], $ledgers['log']);
    }

    public function test_a_payout_above_what_is_available_is_refused(): void
    {
        $user = $this->userWith(100, 90, [90]);
        $before = $this->ledgers($user->id);

        [$toast] = $this->pay($user, ['amount' => '10.01', 'select_type' => 'decrement']);

        $this->assertSame('error', $toast);
        $this->assertSame($before, $this->ledgers($user->id));
    }

    public function test_a_give_back_lowers_the_three_ledgers_by_the_same_amount(): void
    {
        $user = $this->userWith(100, 60, [60]);

        [$toast] = $this->pay($user, ['amount' => '25', 'select_type' => 'increment']);

        $this->assertSame('success', $toast);
        $ledgers = $this->ledgers($user->id);
        $this->assertEquals(35.0, $ledgers['wallet']['cut_amount']);
        $this->assertSame([35.0], $ledgers['monthly']);
        $this->assertSame(['25/increment'], $ledgers['log']);
    }

    public function test_a_give_back_larger_than_what_was_paid_is_refused_not_clamped(): void
    {
        $user = $this->userWith(100, 20, [20]);
        $before = $this->ledgers($user->id);

        [$toast] = $this->pay($user, ['amount' => '20.01', 'select_type' => 'increment']);

        $this->assertSame('error', $toast);
        $this->assertSame($before, $this->ledgers($user->id), 'a give-back above the paid total was clamped and logged in full');
    }

    public function test_a_give_back_above_the_wallets_paid_total_is_refused_even_when_the_monthly_rows_could_absorb_it(): void
    {
        // the wallet paid 20, the monthly rows hold 50: the rows would take 25, the wallet must not
        $user = $this->userWith(500, 20, [30, 20]);
        $before = $this->ledgers($user->id);

        [$toast] = $this->pay($user, ['amount' => '25', 'select_type' => 'increment']);

        $this->assertSame('error', $toast);
        $this->assertSame($before, $this->ledgers($user->id), 'a give-back above what the wallet paid was written because the rows had room');
    }

    public function test_a_give_back_spreads_over_the_monthly_rows_newest_first_and_none_goes_negative(): void
    {
        $user = $this->userWith(500, 50, [30, 20]); // oldest 30, newest 20

        [$toast] = $this->pay($user, ['amount' => '35', 'select_type' => 'increment']);

        $this->assertSame('success', $toast);
        $ledgers = $this->ledgers($user->id);
        $this->assertSame([15.0, 0.0], $ledgers['monthly'], 'newest row 20 -> 0, then 15 off the older one (30 -> 15)');
        $this->assertEquals(15.0, $ledgers['wallet']['cut_amount']);
        $this->assertSame(['35/increment'], $ledgers['log']);
    }

    public function test_a_give_back_the_monthly_rows_cannot_absorb_is_refused_so_the_ledgers_never_disagree(): void
    {
        // the wallet says 50 was paid, the monthly rows only account for 20
        $user = $this->userWith(500, 50, [20]);
        $before = $this->ledgers($user->id);

        [$toast] = $this->pay($user, ['amount' => '30', 'select_type' => 'increment']);

        $this->assertSame('error', $toast);
        $this->assertSame($before, $this->ledgers($user->id));
    }

    public function test_a_failure_in_the_last_write_rolls_back_the_other_two(): void
    {
        $user = $this->userWith(100, 0);
        $before = $this->ledgers($user->id);
        EarningPayoutTransaction::creating(function () {
            throw new \RuntimeException('the log write failed');
        });

        try {
            [$toast] = $this->pay($user, ['amount' => '40', 'select_type' => 'decrement']);
        } finally {
            EarningPayoutTransaction::flushEventListeners();
        }

        $this->assertSame('error', $toast);
        $this->assertSame($before, $this->ledgers($user->id), 'the wallet or the monthly row kept a write whose log never happened');
    }

    // ---------------------------------------------------------------- agency

    private function hostAgency(float $balance, float $cut, array $monthly = []): int
    {
        $agencyId = $this->insertAgency(['type' => 1]);
        DB::table('agency_wallets')->insert(['agency_id' => $agencyId, 'balance' => $balance, 'cut_amount' => $cut, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($monthly as $i => $rowCut) {
            DB::table('agency_target_earnings')->insert([
                'agency_id' => $agencyId, 'earning_usd' => 0, 'cut_amount' => $rowCut, 'month' => 1 + $i, 'year' => 2026,
                'is_paid' => 0, 'created_at' => now()->subDays(30 - $i), 'updated_at' => now(),
            ]);
        }

        return $agencyId;
    }

    private function agencyLedgers(int $agencyId): array
    {
        return [
            'wallet' => (array) DB::table('agency_wallets')->where('agency_id', $agencyId)->first(['balance', 'cut_amount']),
            'monthly' => DB::table('agency_target_earnings')->where('agency_id', $agencyId)->orderBy('id')->pluck('cut_amount')->map(fn ($v) => (float) $v)->all(),
            'log' => DB::table('earning_payout_transactions')->where('type', 1)->where('oid', $agencyId)->orderBy('id')
                ->get(['amount', 'transaction_type'])->map(fn ($r) => (float) $r->amount . '/' . $r->transaction_type)->all(),
        ];
    }

    public function test_the_agency_path_has_the_same_guarantees(): void
    {
        $agency = $this->hostAgency(100, 0);
        $before = $this->agencyLedgers($agency);

        foreach ([['amount' => '500', 'select_type' => 'increment'], ['amount' => '10', 'select_type' => 'zzz'], ['amount' => '-5', 'select_type' => 'decrement']] as $bad) {
            [$toast] = $this->exec(['id' => $agency, 'type' => 'agency'] + $bad);
            $this->assertSame('error', $toast, json_encode($bad));
        }
        $this->assertSame($before, $this->agencyLedgers($agency));

        [$toast] = $this->exec(['id' => $agency, 'type' => 'agency', 'select_type' => 'decrement']);
        $this->assertSame('success', $toast);
        $after = $this->agencyLedgers($agency);
        $this->assertEquals(100.0, $after['wallet']['cut_amount']);
        $this->assertSame([100.0], $after['monthly']);
        $this->assertSame(['-100/decrement'], $after['log']);

        [$toast] = $this->exec(['id' => $agency, 'type' => 'agency', 'amount' => '40', 'select_type' => 'increment']);
        $this->assertSame('success', $toast);
        $back = $this->agencyLedgers($agency);
        $this->assertEquals(60.0, $back['wallet']['cut_amount']);
        $this->assertSame([60.0], $back['monthly']);
        $this->assertSame(['-100/decrement', '40/increment'], $back['log']);

        [$toast] = $this->exec(['id' => $agency, 'type' => 'agency', 'amount' => '60.01', 'select_type' => 'increment']);
        $this->assertSame('error', $toast);
        $this->assertSame($back, $this->agencyLedgers($agency));
    }
}
