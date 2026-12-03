<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

use App\Support\FeatureCalls;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Modules\PaymentGateways\Services\ChargeRepoService;
use Modules\PaymentGateways\Tests\Support\PricesByConversion;
use Modules\Wallet\Services\UserWalletService;
use Modules\Wallet\Support\ConvertRates;

/**
 * A quote of a transfer of dollars to a charge agency (agencyQuote, and the FeatureCall charge_agency.quote the BD's wallet uses) is the same computation the transfer
 * runs: the coins the agency gets and the dollars the sender is really cut (cost_usd) are the quote's, to the cent, for any amount. The cost is not the figure typed
 * (it is the whole coins' worth rounded up to the cent), so a screen that quotes must show cost_usd.
 */
final class AgencyQuoteIsTheCostTest extends AgencyRegressionTestCase
{
    use PricesByConversion;

    protected function setUp(): void
    {
        parent::setUp();
        // a price whose coins are never a whole number of cents, so the cost differs from the dollars typed
        $this->priceByConversion(ConvertRates::AGENT, 7777);
    }

    protected function tearDown(): void
    {
        DB::table('settings')->where('key', ConvertRates::key(ConvertRates::AGENT))->delete();
        Cache::forget('all_settings');
        parent::tearDown();
    }

    /** @return array<string, array{0: string}> */
    public static function amounts(): array
    {
        return ['a whole dollar' => ['1'], 'cents' => ['0.37'], 'odd cents' => ['12.91'], 'a long figure cut to cents' => ['3.456'], 'the smallest' => ['0.01'], 'big' => ['4321.09']];
    }

    /** @dataProvider amounts */
    public function test_the_quote_is_the_coins_and_the_cost_the_transfer_really_takes(string $usd): void
    {
        $host = $this->makeUser(['coin_balance' => 0]);
        UserWalletService::storeTransaction($host->id, 'add', 100000.0, 'user_transaction', 'qa_fixture_fund', [], 'qa_seed');
        DB::table('user_target_earnings')->insert([
            'user_id' => $host->id, 'earning_usd' => '100000', 'agency_earning_usd' => '0', 'db' => '0', 'app_profit' => '0', 'cut_amount' => '0',
            'month' => (int) date('m'), 'year' => (int) date('Y'), 'is_paid' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $agencyId = $this->insertAgency(['app_owner_id' => $this->makeUser()->id, 'type' => 2, 'coins' => 0, 'country_id' => $this->sharedCountryId()]);
        Auth::login($host);

        // the quote first, through the call the BD uses, and the same figures straight from the service
        $quote = FeatureCalls::call('charge_agency.quote', null, $usd);
        $this->assertIsArray($quote, 'the quote call is registered');
        $this->assertSame($quote, app(ChargeRepoService::class)->agencyQuote($usd));
        $this->assertSame(['coins', 'usd', 'cost_usd'], array_keys($quote));

        $answer = app(ChargeRepoService::class)->chargeToAgency($host->fresh(), ShippingAgency::find($agencyId), $usd);

        $cut = (string) DB::table('user_target_earnings')->where('user_id', $host->id)->value('cut_amount');
        $this->assertSame($quote['cost_usd'], bcadd($cut, '0', 2), 'the sender was cut other than the quoted cost');
        $this->assertSame($quote['cost_usd'], bcadd((string) $answer['cost'], '0', 2));
        $this->assertSame($quote['coins'], (int) DB::table('agencies')->where('id', $agencyId)->value('coins'), 'the agency got other than the quoted coins');
    }

    public function test_an_amount_that_is_not_valid_is_refused_by_the_quote_as_by_the_transfer(): void
    {
        foreach (['0', '-1', 'abc', '0.001', '1e3', ''] as $bad) {
            try {
                app(ChargeRepoService::class)->agencyQuote($bad);
                $this->fail("a quote of {$bad} was answered");
            } catch (\Exception $refused) {
                $this->assertSame(__('paymentgateways::api_responses.invalid_amount'), $refused->getMessage());
            }
        }
    }
}
