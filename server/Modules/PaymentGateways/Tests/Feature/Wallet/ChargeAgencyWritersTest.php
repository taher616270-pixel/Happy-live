<?php

namespace Modules\PaymentGateways\Tests\Feature\Wallet;

use Modules\PaymentGateways\Services\ChargeRepoService;
use Modules\PaymentGateways\Entities\ShippingAgency;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * #639 (Youssef's probe). The two writers of a shipping agency's coins in ChargeRepoService - chargeAgencyNew (a user's salary to
 * an agency) and chargeAgency (a host agency to an agency) - took the coins as `usd x rate` in floating point and let MySQL round
 * them into a bigint: 0.004 dollars gave the agency 4 coins and cost the sender 0.00, 0.0049 gave 5 and was logged as 4.90, a
 * negative amount took coins away and a user with no salary row was a null dereference. The coins are now whole, worked out in
 * decimal from a plain figure, the sender pays what they are worth rounded up, and the write goes through the engine.
 */
class ChargeAgencyWritersTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\PaymentGateways\Tests\Support\PricesByConversion;

    /** the coins one dollar buys for a user and for an agency: the one coin price N times the conversion percent of each (the old withdrawal_rate_* settings price nothing now) */
    private function priceAll(int $coinsPerUsd): void
    {
        $this->priceByConversion(\Modules\Wallet\Support\ConvertRates::AGENT, $coinsPerUsd);
        $this->priceByConversion(\Modules\Wallet\Support\ConvertRates::USER, $coinsPerUsd);
    }

    private User $sender;

    private int $hostId;

    private int $shipId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->requireAgencies();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('this guard needs the MySQL schema (row locks, decimal columns).');
        }
        $this->priceAll(1000);
        Cache::flush();

        $this->sender = User::factory()->create(['notification_id' => null]);
        $admin = User::factory()->create(['notification_id' => null]);
        $this->actingAs($this->sender);

        $this->hostId = (int) DB::table('agencies')->insertGetId(['name' => 'host-639', 'type' => 1, 'status' => 1, 'app_owner_id' => $this->sender->id, 'is_frozen' => 0, 'coins' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('users')->where('id', $this->sender->id)->update(['agency_id' => $this->hostId]);
        DB::table('agency_wallets')->insert(['agency_id' => $this->hostId, 'balance' => 1000, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $this->shipId = (int) DB::table('agencies')->insertGetId(['name' => 'ship-639', 'type' => 2, 'status' => 1, 'Shipping_agency' => 1, 'app_owner_id' => $admin->id, 'is_frozen' => 0, 'coins' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $this->sender = $this->sender->fresh();
    }

    private function svc(): ChargeRepoService
    {
        return app(ChargeRepoService::class);
    }

    private function coins(): int
    {
        return (int) DB::table('agencies')->where('id', $this->shipId)->value('coins');
    }

    private function hostCut(): float
    {
        return (float) DB::table('agency_wallets')->where('agency_id', $this->hostId)->value('cut_amount');
    }

    private function chargeRows(): array
    {
        return DB::table('charges')->where('user_id', $this->shipId)->where('user_type', 'agency')->get(['amount', 'usd', 'balance_before'])->map(fn ($r) => [(int) $r->amount, (float) $r->usd, (int) $r->balance_before])->all();
    }

    private function salaryRow(float $earning = 50): void
    {
        DB::table('users_wallets')->where('user_id', $this->sender->id)->delete();
        DB::table('users_wallets')->insert(['user_id' => $this->sender->id, 'balance' => $earning, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('user_target_earnings')->where('user_id', $this->sender->id)->delete();
        DB::table('user_target_earnings')->insert(['user_id' => $this->sender->id, 'month' => date('m'), 'year' => date('Y'), 'earning_usd' => $earning, 'agency_earning_usd' => 0, 'db' => 0, 'app_profit' => 0, 'cut_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function userCut(): float
    {
        return (float) DB::table('user_target_earnings')->where('user_id', $this->sender->id)->value('cut_amount');
    }

    /**
     * Both writers read the host agency (its wallet, the sender's earnings row) from the agencies feature through feature calls. Without that
     * feature nobody answers, every payment is refused ("agency not founded"), and a test that expects the coins to move cannot mean anything:
     * so it says so and skips, instead of failing for a reason that is not the writer's, or "passing" a refusal for the wrong reason.
     */
    private function requireAgencies(): void
    {
        if (! Schema::hasColumn('users', 'agency_id') || ! Schema::hasTable('agency_wallets') || ! \App\Support\FeatureCalls::has('host_agencies.find_active') ||! \App\Support\FeatureCalls::has('host_agency_wallet.adjust_paid')) {
            $this->markTestSkipped('needs the agencies feature (host agency directory and wallet), which is not installed in this run.');
        }
    }

    /** @return 'ok'|'refused' */
    private function hostPays(mixed $usd): string
    {
        $this->requireAgencies();

        try {
            $this->svc()->chargeDollarForOwner_to_agency($this->sender, $this->shipId, $usd);

            return 'ok';
        } catch (\Throwable) {
            return 'refused';
        }
    }

    /** @return 'ok'|'refused' */
    private function userPays(mixed $usd): string
    {
        $this->requireAgencies();

        try {
            DB::beginTransaction();
            $this->svc()->chargeToAgency($this->sender, ShippingAgency::findOrFail($this->shipId), $usd);
            DB::commit();

            return 'ok';
        } catch (\Throwable) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            return 'refused';
        }
    }

    /** @return array<string, array{0: mixed}> */
    public static function badFigures(): array
    {
        return [
            'below a cent 0.004' => ['0.004'],
            'below a cent 0.0049' => ['0.0049'],
            'one thousandth' => ['0.001'],
            'exponent' => ['1e-3'],
            'zero' => ['0'],
            'negative' => ['-5'],
            'huge' => ['1e30'],
            'not a number' => ['abc'],
            'NAN' => [NAN],
            'INF' => [INF],
            'over the ceiling' => ['1000001'],
            'array' => [[5]],
            'padded' => ['5 x'],
        ];
    }

    // ---------------------------------------------------------------- chargeAgency (a host agency pays an agency)

    /** @dataProvider badFigures */
    public function test_a_host_agency_paying_a_malformed_figure_moves_nothing(mixed $usd): void
    {
        $this->assertSame('refused', $this->hostPays($usd));

        $this->assertSame(0, $this->coins());
        $this->assertSame(0.0, $this->hostCut());
        $this->assertSame([], $this->chargeRows());
    }

    public function test_a_host_agency_pays_whole_coins_and_is_cut_what_they_are_worth(): void
    {
        $this->assertSame('ok', $this->hostPays('2.5'));
        $this->assertSame(2500, $this->coins());
        $this->assertEqualsWithDelta(2.5, $this->hostCut(), 0.0001);
        $this->assertSame([[2500, 2.5, 0]], $this->chargeRows(), 'the ledger row carries the coins, the dollars and the balance before');
    }

    public function test_a_figure_with_a_third_decimal_pays_for_the_coins_it_gives_never_less(): void
    {
        // 0.0149 is cut to 0.01 dollars = 10 coins at 1000/dollar: the agency is cut exactly 0.01, not 0.0149 rounded to 0.01 by the column
        $this->assertSame('ok', $this->hostPays('0.0149'));

        $this->assertSame(10, $this->coins());
        $this->assertEqualsWithDelta(0.01, $this->hostCut(), 0.0001);
    }

    public function test_the_coins_given_never_exceed_what_the_dollars_cut_are_worth_at_an_awkward_rate(): void
    {
        $this->priceAll(3);
        Cache::flush();

        $this->assertSame('ok', $this->hostPays('0.5'));   // 1.5 coins -> 1 coin; 1 coin is worth 0.3333..., cut rounded up to 0.34

        $this->assertSame(1, $this->coins());
        $this->assertEqualsWithDelta(0.34, $this->hostCut(), 0.0001);
        $this->assertGreaterThanOrEqual(1 / 3, $this->hostCut());
    }

    public function test_a_direct_call_of_the_writer_with_a_hostile_amount_changes_nothing(): void
    {
        DB::table('agencies')->where('id', $this->shipId)->update(['coins' => 10]);

        foreach ([-5, 0, 0.5, 1e30, 'abc', NAN, INF, '1.5'] as $amount) {
            try {
                DB::transaction(fn () => $this->svc()->chargeAgency($this->sender, ShippingAgency::findOrFail($this->shipId), 'host_agency', $amount, 1.0, true));
                $this->fail('accepted ' . var_export($amount, true));
            } catch (\Throwable $e) {
                $this->assertNotInstanceOf(\Illuminate\Database\QueryException::class, $e, 'the database was reached with ' . var_export($amount, true));
            }
        }
        $this->assertSame(10, $this->coins());
        $this->assertSame([], $this->chargeRows());
    }

    // ---------------------------------------------------------------- chargeAgencyNew (a user's salary pays an agency)

    /** @dataProvider badFigures */
    public function test_a_users_salary_paying_a_malformed_figure_moves_nothing(mixed $usd): void
    {
        $this->salaryRow();

        $this->assertSame('refused', $this->userPays($usd));

        $this->assertSame(0, $this->coins());
        $this->assertSame(0.0, $this->userCut());
        $this->assertSame([], $this->chargeRows());
    }

    public function test_a_users_salary_pays_whole_coins_and_is_cut_what_they_are_worth(): void
    {
        $this->salaryRow();

        $this->assertSame('ok', $this->userPays('1.5'));

        $this->assertSame(1500, $this->coins());
        $this->assertEqualsWithDelta(1.5, $this->userCut(), 0.0001);
        $this->assertSame([[1500, 1.5, 0]], $this->chargeRows());
    }

    public function test_the_coins_passed_by_the_caller_are_ignored_and_worked_out_again(): void
    {
        $this->salaryRow();

        // the controller hands over `usd x rate` as a float (4 here, from 0.0049 x 1000 = 4.9 rounded by the database)
        $this->assertSame('refused', $this->userPays(0.0049));
        $this->assertSame(0, $this->coins());
    }

    public function test_a_user_without_a_salary_row_is_refused_in_words_not_with_a_null_dereference(): void
    {
        DB::table('user_target_earnings')->where('user_id', $this->sender->id)->delete();

        try {
            DB::beginTransaction();
            $this->svc()->chargeToAgency($this->sender, ShippingAgency::findOrFail($this->shipId), '4');
            DB::commit();
            $this->fail('accepted');
        } catch (\Exception $e) {
            DB::rollBack();
            $this->assertSame(\Exception::class, get_class($e), 'a TypeError/Error is a 500');
            $this->assertSame(__('wallet::api_responses.insufficient_balance'), $e->getMessage());
        }

        $this->assertSame(0, $this->coins());
    }

    public function test_a_figure_that_pays_less_than_one_coin_at_a_low_rate_is_refused(): void
    {
        $this->priceAll(50);
        Cache::flush();
        $this->salaryRow();

        $this->assertSame('refused', $this->hostPays('0.01'), '0.01 x 50 = half a coin');
        $this->assertSame('refused', $this->userPays('0.01'));
        $this->assertSame(0, $this->coins());
        $this->assertSame([], $this->chargeRows());
    }

    public function test_the_ledger_row_remembers_the_balance_the_agency_had_before(): void
    {
        DB::table('agencies')->where('id', $this->shipId)->update(['coins' => 40]);
        $this->salaryRow();

        $this->hostPays('1');   // 40 -> 1040
        $this->userPays('2');   // 1040 -> 3040

        $this->assertSame([[1000, 1.0, 40], [2000, 2.0, 1040]], $this->chargeRows());
        $this->assertSame(3040, $this->coins());
    }

    // ---------------------------------------------------------------- #647: the salary a transfer is paid from

    public function test_the_user_to_user_transfer_of_a_sender_without_a_salary_row_is_refused_in_words(): void
    {
        $receiver = User::factory()->create(['notification_id' => null]);

        try {
            $this->svc()->chargeTo($this->sender->fresh(), $receiver, '4');
            $this->fail('accepted a sender with no salary row');
        } catch (\Exception $e) {
            $this->assertSame(\Exception::class, get_class($e));
            $this->assertSame(__('wallet::api_responses.insufficient_balance'), $e->getMessage());
        }
        $this->assertSame(0, (int) DB::table('users')->where('id', $receiver->id)->value('coin_balance'));
    }

    // ---------------------------------------------------------------- the engine and the ratchet

    public function test_both_writes_are_locked_increments_through_the_engine(): void
    {
        $this->salaryRow();
        $locks = 0;
        $writes = [];
        DB::listen(function ($q) use (&$locks, &$writes) {
            if (str_contains($q->sql, 'from `agencies`') && str_contains($q->sql, 'for update')) {
                $locks++;
            }
            if (preg_match('/update\s+`agencies`\s+set\s+`coins`/i', $q->sql)) {
                $writes[] = $q->sql;
            }
        });

        $this->hostPays('1');
        $this->userPays('1');

        $this->assertGreaterThanOrEqual(2, $locks, 'an agency row was credited without a lock');
        $this->assertCount(2, $writes);
        foreach ($writes as $sql) {
            $this->assertStringContainsString('`coins` = `coins` +', $sql, 'a declared balance, not an increment');
        }
    }

    public function test_the_two_writers_are_off_the_ratchet_baseline(): void
    {
        $source = (string) file_get_contents(base_path('Modules/PaymentGateways/Services/ChargeRepoService.php'));

        $this->assertStringNotContainsString("increment('coins'", $source);
        $this->assertStringNotContainsString('increment("coins"', $source);
    }
}
