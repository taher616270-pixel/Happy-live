<?php

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\PaymentGateways\Services\ChargeRepoService;

/**
 * A shipping agency moving coins to ITSELF moves nothing, yet wrote a "sent" charge row, and the agents list is ranked by those rows
 * (review 2026-11-03, P3). It is refused now and writes nothing.
 */
class AgencySelfTransferWritesNoRowTest extends AgencyRegressionTestCase
{
    public function test_an_agency_cannot_pay_itself_to_climb_the_sent_ranking(): void
    {
        $owner = $this->makeUser();
        $agencyId = $this->insertAgency(['type' => 2, 'status' => 1, 'is_frozen' => 0, 'coins' => 10, 'app_owner_id' => $owner->id, 'country_id' => $this->sharedCountryId()]);
        Auth::login($owner);

        try {
            app(ChargeRepoService::class)->chargeAgencyToAnother($owner, new Request(['type' => 'agency', 'id' => $agencyId, 'amount' => 1]));
            $this->fail('a transfer to the agency itself was accepted');
        } catch (\Exception $e) {
            $this->assertStringContainsString('own agency', $e->getMessage());
        }

        $this->assertSame(0, DB::table('charges')->where('charger_type', 'agency')->where('charger_id', $agencyId)->count(), 'a self transfer wrote a sent-charge row');
        $this->assertSame(10, (int) DB::table('agencies')->where('id', $agencyId)->value('coins'));
    }

    public function test_control_a_transfer_to_another_agency_still_writes_its_row(): void
    {
        $owner = $this->makeUser();
        $country = $this->sharedCountryId();
        $agencyId = $this->insertAgency(['type' => 2, 'status' => 1, 'is_frozen' => 0, 'coins' => 10, 'app_owner_id' => $owner->id, 'country_id' => $country]);
        $other = $this->insertAgency(['type' => 2, 'status' => 1, 'is_frozen' => 0, 'coins' => 0, 'app_owner_id' => $this->makeUser()->id, 'country_id' => $country]);
        Auth::login($owner);

        app(ChargeRepoService::class)->chargeAgencyToAnother($owner, new Request(['type' => 'agency', 'id' => $other, 'amount' => 1]));

        $this->assertSame(1, DB::table('charges')->where('charger_type', 'agency')->where('charger_id', $agencyId)->count());
        $this->assertSame(1, (int) DB::table('agencies')->where('id', $other)->value('coins'));
    }
}
