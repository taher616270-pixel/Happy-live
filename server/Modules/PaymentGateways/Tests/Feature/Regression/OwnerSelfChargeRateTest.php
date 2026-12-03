<?php

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Entities\AgencyWallet;
use Modules\AgencyApp\Services\AgencyWalletHelper;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\PaymentGateways\Services\ChargeRepoService;
use Modules\PaymentGateways\Tests\Support\PricesByConversion;
use Modules\Wallet\Support\ConvertRates;

/**
 * Owner decision 2026-11-13: dollars to coins is priced by three conversion percents (SELF, USER, AGENT).
 * An agency owner charging from the agency's earnings to HIMSELF is SELF; to any other user it stays USER.
 */
class OwnerSelfChargeRateTest extends AgencyRegressionTestCase
{
    use PricesByConversion;

    private const SELF_RATE = 3000;

    private const USER_RATE = 7000;

    protected function setUp(): void
    {
        parent::setUp();
        $this->priceByConversion(ConvertRates::SELF, self::SELF_RATE);
        $this->priceByConversion(ConvertRates::USER, self::USER_RATE);
        $this->priceByConversion(ConvertRates::AGENT, 9000);
    }

    protected function tearDown(): void
    {
        DB::table('settings')->whereIn('key', [ConvertRates::key(ConvertRates::AGENT), ConvertRates::key(ConvertRates::USER), ConvertRates::key(ConvertRates::SELF)])->delete();
        Cache::forget('all_settings');
        parent::tearDown();
    }

    private function ownerWithAgency(float $balance): User
    {
        $owner = $this->makeUser(['coin_balance' => 0, 'earnings_transfer_enabled' => 0]);
        $agencyId = $this->insertAgency([
            'app_owner_id' => $owner->id, 'type' => 1, 'status' => 1, 'is_frozen' => 0, 'coins' => 0,
            'country_id' => $this->sharedCountryId(),
        ]);
        DB::table('users')->where('id', $owner->id)->update(['agency_id' => $agencyId]);
        AgencyWalletHelper::addBalance($agencyId, (string) $balance, 'agency_commission');

        return $owner->fresh();
    }

    public function test_owner_charging_himself_is_priced_by_the_self_percent(): void
    {
        $owner = $this->ownerWithAgency(100);
        Auth::login($owner);

        [, $coins] = app(ChargeRepoService::class)->chargeDollarForOwner($owner, $owner->id, 4);

        // what the coin price N says (the figure is computed by the same rounding as the code, so a server whose N is not 10,000 agrees)
        $self = (int) ConvertRates::coinsForUsd('4.00', ConvertRates::SELF)['coins'];
        $user = (int) ConvertRates::coinsForUsd('4.00', ConvertRates::USER)['coins'];
        $this->assertNotSame($self, $user, 'the two percents must price differently');
        $this->assertSame($self, $coins);
        $this->assertSame($self, (int) DB::table('users')->where('id', $owner->id)->value('coin_balance'));
    }

    public function test_owner_charging_another_user_is_still_priced_by_the_user_percent(): void
    {
        $owner = $this->ownerWithAgency(100);
        $other = $this->makeUser(['coin_balance' => 0, 'earnings_transfer_enabled' => 0]);
        Auth::login($owner);

        [, $coins] = app(ChargeRepoService::class)->chargeDollarForOwner($owner, $other->id, 4);

        $user = (int) ConvertRates::coinsForUsd('4.00', ConvertRates::USER)['coins'];
        $this->assertSame($user, $coins);
        $this->assertSame($user, (int) DB::table('users')->where('id', $other->id)->value('coin_balance'));
    }
}
