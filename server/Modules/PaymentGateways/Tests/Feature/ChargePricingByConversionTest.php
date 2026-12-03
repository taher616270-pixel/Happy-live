<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateways\Http\Controllers\Api\V1\ChargeController;
use Modules\PaymentGateways\Services\ChargeRepoService;
use Modules\PaymentGateways\Tests\Support\PricesByConversion;
use Modules\Wallet\Support\CoinRate;
use Modules\Wallet\Support\ConvertRates;
use Tests\TestCase;

/**
 * The charge screens price dollars into coins by the ONE coin price N times the conversion percent of the destination (the wallet's ConvertRates), never by
 * a `withdrawal_rate_*` setting of their own and never at a default of 1: with N = 10,000 and a stale old setting of 7,000 the quote is 10,000; a destination
 * with no percent has no quote (null) and a charge to it is refused.
 */
final class ChargePricingByConversionTest extends TestCase
{
    use DatabaseTransactions;
    use PricesByConversion;

    private function quote(): array
    {
        $user = User::forceCreate(['name' => 'QA price', 'uid' => (string) random_int(960000000, 969999999), 'email' => 'qa-pr-' . uniqid() . '@example.test', 'password' => bcrypt('x')]);
        $request = Request::create('/api/agencies/charge-rates', 'GET');
        $request->setUserResolver(fn () => $user);

        return app(ChargeController::class)->chargeRates($request)->getData(true)['data']['rates'];
    }

    private function clearPercents(): void
    {
        foreach ([ConvertRates::SELF, ConvertRates::USER, ConvertRates::AGENT] as $destination) {
            DB::table('settings')->where('key', ConvertRates::key($destination))->delete();
        }
        Cache::forget('all_settings');
    }

    public function test_the_quote_is_n_times_the_percent_and_ignores_an_old_rate_setting(): void
    {
        $this->assertSame(10000, app(\App\Contracts\CoinRate::class)->current(), 'the test reads the price a new server is seeded with');
        $this->clearPercents();
        DB::table('settings')->updateOrInsert(['key' => 'withdrawal_rate_user_to_user'], ['value' => '7000', 'updated_at' => now(), 'created_at' => now()]);
        Cache::forget('all_settings');
        $this->priceByConversion(ConvertRates::USER, 10000);   // 100%: the user gets the full price N
        $this->priceByConversion(ConvertRates::AGENT, 9000);   // 90%

        $rates = $this->quote();

        $this->assertEquals(10000, $rates['user'], 'N, not the stale 7,000');
        $this->assertEquals(9000, $rates['agency'], 'N x 90%');
        $this->assertNull($rates['self'], 'no percent for a charge to oneself: no quote, no invented number');
    }

    public function test_a_change_of_the_conversion_percent_changes_the_quote_at_once(): void
    {
        $this->clearPercents();
        $this->priceByConversion(ConvertRates::AGENT, 5000);
        $this->assertEquals(5000, $this->quote()['agency']);

        $this->priceByConversion(ConvertRates::AGENT, 2500);
        $this->assertEquals(2500, $this->quote()['agency']);
    }

    public function test_the_agency_charge_is_priced_by_the_percent_and_refused_without_one(): void
    {
        $service = app(ChargeRepoService::class);
        $price = new \ReflectionMethod($service, 'agencyCoinsForUsd');
        $price->setAccessible(true);

        $this->clearPercents();
        try {
            $price->invoke($service, '10.00');
            $this->fail('a charge to an agency with no percent was priced');
        } catch (\Exception $e) {
            $this->assertSame(__('paymentgateways::api_responses.service_unavailable'), $e->getMessage(), 'refused because there is no price, not because of the amount');
        }

        $this->priceByConversion(ConvertRates::AGENT, 8000);   // N x 80%
        [$coins, $dollars] = $price->invoke($service, '10.00');
        $this->assertSame(80000, $coins, '10 dollars at 8,000 coins a dollar');
        $this->assertSame('10.00', $dollars);
    }
}
