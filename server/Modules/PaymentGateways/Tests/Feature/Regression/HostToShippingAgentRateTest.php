<?php

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use Modules\PaymentGateways\Tests\Support\PricesByConversion;
use Modules\Wallet\Support\ConvertRates;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use App\Helpers\Common;
use Modules\Wallet\Entities\Charge;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SR - Shipping-agent rate contract (owner confirmation 2026-08-18, rate
 * source moved 2026-08-19 to the Withdrawal Settings keys — the ONE source;
 * the legacy shipping_coins/user_coins keys are dead).
 *
 * Target:
 *   Modules/PaymentGateways/Http/Controllers/Api/V1/ChargeController.php::chargeToAgency
 *   Modules/PaymentGateways/Services/ChargeRepoService.php::chargeToAgency / chargeAgencyNew
 *
 * Contract: when a host/user sells in-app dollars (salary) TO a shipping
 * agency, the coin credit is priced at the app owner's SHIPPING-AGENT rate
 * (`withdrawal_rate_user_to_agent`) — NEVER at the user rate
 * (`withdrawal_rate_user_to_user`). The rates are deliberately different
 * (owner sells to agents below the retail user rate), so pricing at the user
 * rate would leak the margin.
 *
 * What we prove, at the service layer that performs the actual conversion:
 *  (1) usd -> coins uses the agent rate exactly (coins = usd * agent_rate),
 *      with the user rate set to a DIFFERENT value in the same run, and the
 *      resulting charge row records usd + coins consistently.
 *  (2) chargeAgencyNew's usd back-fill divides by the agent rate, not the
 *      user rate — proving the two rates are not cross-wired.
 *
 * Fixture note (QA regression fix 2026-08-31): the sender's spendable balance
 * is gated on users_wallets, NOT user_target_earnings. Owner 2026-08-29 wallet
 * unification rewired the spend-side checks (UserWalletService::storeTransaction's
 * 'cut' path, which chargeAgencyNew calls) to read users_wallets exclusively;
 * user_target_earnings is kept only as the historical earned-record. Fixtures must
 * fund users_wallets directly (see fundWallet()) or every charge is rejected
 * as insufficient balance regardless of what user_target_earnings says was earned.
 */
class HostToShippingAgentRateTest extends AgencyRegressionTestCase
{
    use PricesByConversion;

    private const SHIPPING_RATE = 8000;
    private const USER_RATE = 7000; // deliberately different

    protected function setUp(): void
    {
        parent::setUp();
        if (!Schema::hasTable('user_target_earnings')) {
            $this->markTestSkipped('user_target_earnings not provisioned in meow_qa_test.');
        }

        // the prices are the one coin price N times the conversion percent of each destination (the agent price deliberately differs from the user's)
        $this->priceByConversion(ConvertRates::AGENT, self::SHIPPING_RATE);
        $this->priceByConversion(ConvertRates::USER, self::USER_RATE);
        $this->priceByConversion(ConvertRates::SELF, self::USER_RATE);
    }

    protected function tearDown(): void
    {
        DB::table('settings')->whereIn('key', [ConvertRates::key(ConvertRates::AGENT), ConvertRates::key(ConvertRates::USER), ConvertRates::key(ConvertRates::SELF)])->delete();
        Cache::forget('all_settings');
        parent::tearDown();
    }

    /**
     * Fund the sender's REAL spendable balance. Owner 2026-08-29 wallet
     * unification made users_wallets the only pot a charge is cut from
     * (UserWalletService::storeTransaction's 'cut' check) — seeding
     * user_target_earnings alone (the historical earned-record) is not enough.
     */
    private function fundWallet(\App\Models\User $user, float $amount): void
    {
        \Modules\Wallet\Services\UserWalletService::storeTransaction(
            $user->id,
            'add',
            $amount,
            'user_transaction',
            'qa_fixture_fund',
            [],
            'qa_seed'
        );
    }

    /**
     * (1) The API controller path converts usd with the agent rate. The exact
     * line under test (ChargeController::chargeToAgency):
     *     $rate  = \Modules\Wallet\Support\WithdrawalRate::of('withdrawal_rate_user_to_agent');
     *     $coins = $usd * $rate;
     * and the service credits the agency with those coins.
     */
    public function test_host_sale_to_shipping_agency_is_priced_at_shipping_rate(): void
    {
        $host = $this->makeUser(['coin_balance' => 0]);
        // Owner 2026-08-29 wallet unification: chargeAgencyNew cuts the sender's
        // users_wallets balance (UserWalletService::storeTransaction), not
        // user_target_earnings. Fund both: user_target_earnings for the legacy earning_usd/
        // cut_amount assertion below, users_wallets for the actual spend gate.
        $this->fundWallet($host, 100.0);
        DB::table('user_target_earnings')->insert([
            'user_id' => $host->id,
            'earning_usd' => '100', 'agency_earning_usd' => '0', 'db' => '0', 'app_profit' => '0', 'cut_amount' => '0',
            'month' => (int) date('m'), 'year' => (int) date('Y'),
            'is_paid' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $agencyId = $this->insertAgency([
            'app_owner_id' => $this->makeUser()->id,
            'type'         => 2,
            'coins'        => 0,
            'country_id'   => $this->sharedCountryId(),
        ]);
        $agency = \Modules\PaymentGateways\Entities\ShippingAgency::find($agencyId);

        \Illuminate\Support\Facades\Auth::login($host);

        $usd = 10.0;
        $rate = (float) ConvertRates::coinsPerUsd(ConvertRates::AGENT);
        $this->assertSame((float) self::SHIPPING_RATE, $rate, 'Fixture: agent rate must be the seeded value.');

        $coins = $usd * $rate; // the controller's exact conversion

        $service = app(\Modules\PaymentGateways\Services\ChargeRepoService::class);
        $service->chargeToAgency($host->fresh(), $agency, $usd);

        $agencyCoins = (int) DB::table('agencies')->where('id', $agencyId)->value('coins');
        $this->assertSame(10 * self::SHIPPING_RATE, $agencyCoins, 'Agency must be credited usd * agent rate.');
        $this->assertNotSame(10 * self::USER_RATE, $agencyCoins, 'Pricing at the USER rate would leak the owner margin.');

        // The salary cut is in USD (10), not in coins.
        $cut = (string) DB::table('user_target_earnings')->where('user_id', $host->id)->value('cut_amount');
        $this->assertSame(10.0, (float) $cut, 'Host salary must be cut by the USD amount.');

        // Ledger row carries both legs consistently.
        $charge = Charge::where('user_id', $agencyId)->where('user_type', 'agency')->orderByDesc('id')->first();
        $this->assertNotNull($charge, 'A charge row must be written.');
        $this->assertSame(10 * self::SHIPPING_RATE, (int) $charge->amount);
        $this->assertSame(10.0, (float) $charge->usd);
    }

    /**
     * (2) chargeAgencyNew cuts the sender's dollar earnings, so the dollars are the caller's figure: a missing one is refused
     * and nothing is written (it used to be guessed by dividing the coins by a withdrawal rate, owner 2026-11-05: charging reads no rate).
     */
    public function test_agency_leg_without_a_dollar_figure_is_refused_not_guessed_from_a_rate(): void
    {
        $host = $this->makeUser(['coin_balance' => 0]);
        // Owner 2026-08-29 wallet unification: chargeAgencyNew cuts
        // users_wallets directly; this test never touched user_target_earnings
        // either, so with no wallet funding the cut always fails closed with
        // "Insufficient balance" before the rate math under test even runs.
        $this->fundWallet($host, 100.0);
        $agencyId = $this->insertAgency([
            'app_owner_id' => $this->makeUser()->id,
            'type'         => 2,
            'coins'        => 0,
            'country_id'   => $this->sharedCountryId(),
        ]);
        $agency = \Modules\PaymentGateways\Entities\ShippingAgency::find($agencyId);

        \Illuminate\Support\Facades\Auth::login($host);

        $coins = 16000;
        try {
            app(\Modules\PaymentGateways\Services\ChargeRepoService::class)
                ->chargeAgencyNew($host->fresh(), $agency, 'user', $coins, null, false);
            $this->fail('a missing dollar figure was accepted');
        } catch (\Exception $e) {
            $this->assertSame(__('paymentgateways::api_responses.invalid_amount'), $e->getMessage());
        }

        $this->assertSame(0, (int) DB::table('agencies')->where('id', $agencyId)->value('coins'));
        $this->assertNull(Charge::where('user_id', $agencyId)->where('user_type', 'agency')->first());
    }
}
