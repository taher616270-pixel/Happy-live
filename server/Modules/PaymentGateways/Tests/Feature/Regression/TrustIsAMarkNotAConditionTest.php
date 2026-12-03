<?php

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\PaymentGateways\Contracts\ChargeAgencyGrants;
use Modules\PaymentGateways\Http\Controllers\Api\V1\ChargeController;
use Modules\PaymentGateways\Services\ChargeRepoService;
use Modules\Wallet\Support\ConvertRates;

/**
 * Owner 2026-11-05: an agency being trusted (the grant in charge_agencies, the blue check later) is a MARK and nothing else. It is not a
 * condition to be charged by a user or by an owner, so the old "reliable agencies only" switch (settings
 * transfer_salary_reliable_shipping_agency = 1) must not refuse an agency that holds no grant. What stays: the agency must exist and must
 * not be frozen, and the grants themselves (grant / revoke / list) keep working for the admin and for the withdrawal feature that reads them.
 */
class TrustIsAMarkNotAConditionTest extends AgencyRegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // the old switch is ON in the row, as a server that used it would still carry
        settings()->set('transfer_salary_reliable_shipping_agency', '1');
        // the one price (N x the agency percent): with no percent the charge is refused before it reaches the balance check this file waits for
        ConvertRates::set(ConvertRates::AGENT, 10000);
        DB::table('settings')->updateOrInsert(['key' => 'stop_charge'], ['value' => '0']);
        foreach (['transfer_salary_reliable_shipping_agency', 'all_settings', 'stop_charge', 'settings.stop_charge', 'convert_pct_dollar_agent', 'settings.convert_pct_dollar_agent'] as $key) {
            Cache::forget($key);
        }
    }

    protected function tearDown(): void
    {
        // settings() writes outside the test transaction: leave the retired switch off for whoever runs next
        settings()->set('transfer_salary_reliable_shipping_agency', '0');
        settings()->set(ConvertRates::key(ConvertRates::AGENT), '');

        parent::tearDown();
    }

    private function untrustedAgency(int $isFrozen = 0): int
    {
        $id = $this->insertAgency([
            'type' => 2, 'status' => 1, 'is_frozen' => $isFrozen, 'coins' => 0,
            'country_id' => $this->sharedCountryId(),
        ]);
        $this->assertNotContains($id, app(ChargeAgencyGrants::class)->grantedIds(), 'control: the agency holds no mark');

        return $id;
    }

    private function request(array $data, User $user): Request
    {
        $r = new Request();
        $r->merge($data);
        $r->setUserResolver(fn () => $user);
        Auth::login($user);

        return $r;
    }

    public function test_an_owner_can_charge_an_agency_that_holds_no_mark(): void
    {
        $agencyId = $this->untrustedAgency();
        $this->mock(ChargeRepoService::class, function ($mock) {
            $mock->shouldReceive('chargeDollarForOwner_to_agency')->once()->andThrow(new \Exception('past-the-gate'));
        });
        $user = $this->makeUser(['earnings_transfer_enabled' => 0, 'is_bd' => 0]);

        $response = app(ChargeController::class)->ChargeDollarForOwner_to_agency($this->request(['id' => $agencyId, 'amount' => 10], $user));

        $this->assertSame(400, $response->getStatusCode(), 'the call reached the charge itself');
        $this->assertSame('past-the-gate', json_decode($response->getContent(), true)['message']);
    }

    public function test_a_user_can_charge_an_agency_that_holds_no_mark(): void
    {
        $agencyId = $this->untrustedAgency();
        $user = $this->makeUser(['earnings_transfer_enabled' => 0, 'is_bd' => 0]);

        $response = app(ChargeController::class)->chargeToAgency($this->request(['to_id' => $agencyId, 'usd' => 5, 'amount' => 5], $user));

        // refused by the user's own balance (407), which sits AFTER the old trust check (403)
        $this->assertSame(407, $response->getStatusCode(), (string) $response->getContent());
    }

    public function test_a_frozen_agency_is_still_refused_whatever_its_mark(): void
    {
        $agencyId = $this->untrustedAgency(1);
        $user = $this->makeUser(['earnings_transfer_enabled' => 0, 'is_bd' => 0]);

        $response = app(ChargeController::class)->chargeToAgency($this->request(['to_id' => $agencyId, 'usd' => 5, 'amount' => 5], $user));

        $this->assertSame(404, $response->getStatusCode(), 'frozen is a different guard from trust and it stays');
    }

    public function test_a_missing_agency_is_still_refused(): void
    {
        $user = $this->makeUser(['earnings_transfer_enabled' => 0, 'is_bd' => 0]);

        $response = app(ChargeController::class)->chargeToAgency($this->request(['to_id' => 999999999, 'usd' => 5, 'amount' => 5], $user));

        $this->assertSame(422, $response->getStatusCode(), 'only a real agency can receive');
    }

    public function test_the_mark_itself_still_grants_and_revokes(): void
    {
        $agencyId = $this->untrustedAgency();
        $grants = app(ChargeAgencyGrants::class);

        $grants->grant($agencyId);
        $this->assertTrue($grants->isGranted($agencyId));
        $this->assertContains($agencyId, $grants->grantedIds());

        $grants->revoke($agencyId);
        $this->assertFalse($grants->isGranted($agencyId));
    }
}
