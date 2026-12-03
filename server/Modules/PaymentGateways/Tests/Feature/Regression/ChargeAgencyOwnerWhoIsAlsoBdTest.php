<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\AgencyApp\Services\AgencyWalletHelper;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\PaymentGateways\Http\Controllers\Api\V1\ChargeController;
use Modules\PaymentGateways\Tests\Support\PricesByConversion;
use Modules\Wallet\Support\ConvertRates;
use Symfony\Component\HttpFoundation\Response;

/**
 * The roles are independent (owner decision 11-14, 11-18): one person may be a BD, a charge agency owner and a host and earn from all of them.
 * A charge agency owner who is also a BD was refused every charge with 407 "You are BD, You can't charge".
 */
final class ChargeAgencyOwnerWhoIsAlsoBdTest extends AgencyRegressionTestCase
{
    use PricesByConversion;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Queue::fake();
        Cache::put('host_agency', 1);
        DB::table('settings')->updateOrInsert(['key' => 'stop_charge'], ['value' => '0', 'updated_at' => now(), 'created_at' => now()]);
        Cache::forget('stop_charge');
    }

    public function test_a_charge_agency_owner_who_is_a_bd_sends_coins_to_a_user(): void
    {
        $owner = $this->makeUser(['coin_balance' => 1000, 'earnings_transfer_enabled' => 0, 'is_bd' => 1]);
        // the send spends the agency coins (owner 2026-11-21); his own 1000 must not move
        $agencyId = $this->insertAgency(['app_owner_id' => $owner->id, 'type' => 2, 'status' => 1, 'is_frozen' => 0, 'coins' => 1000, 'country_id' => $this->sharedCountryId()]);
        $other = $this->makeUser(['coin_balance' => 0]);

        $token = User::findOrFail($owner->id)->createToken('qa')->plainTextToken;
        Cache::forget('latest_token_id_' . $owner->id);
        $answer = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/agencies/charge_co_for_users', ['amount' => 300, 'to_user_id' => $other->id]);

        $this->assertNotSame(407, $answer->getStatusCode(), 'a BD is not refused as a BD: ' . $answer->getContent());
        $this->assertTrue((bool) $answer->json('success'), (string) $answer->getContent());
        $this->assertSame(700, (int) DB::table('agencies')->where('id', $agencyId)->value('coins'));
        $this->assertSame(1000, (int) DB::table('users')->where('id', $owner->id)->value('coin_balance'));
        $this->assertSame(300, (int) DB::table('users')->where('id', $other->id)->value('coin_balance'));
    }

    /** the controller entry the app reaches (POST charge_dollar_for_owner is ChargeDollarForOwner, which dispatches by type) with the user the request carries */
    private function answer(string $method, User $as, array $body): Response
    {
        $request = Request::create('/', 'POST', $body);
        $request->setUserResolver(fn () => $as);
        $this->actingAs($as);

        return app(ChargeController::class)->$method($request);
    }

    public function test_a_host_agency_owner_who_is_a_bd_sends_the_wallet_dollars_to_a_user(): void
    {
        $this->priceByConversion(ConvertRates::USER, 7000);
        $owner = $this->makeUser(['coin_balance' => 0, 'earnings_transfer_enabled' => 0, 'is_bd' => 1]);
        $agencyId = $this->insertAgency(['app_owner_id' => $owner->id, 'type' => 1, 'status' => 1, 'is_frozen' => 0, 'country_id' => $this->sharedCountryId()]);
        DB::table('users')->where('id', $owner->id)->update(['agency_id' => $agencyId]);
        AgencyWalletHelper::addBalance($agencyId, '100', 'agency_commission');
        $friend = $this->makeUser(['coin_balance' => 0]);

        $answer = $this->answer('ChargeDollarForOwner', User::findOrFail($owner->id), ['type' => 'user', 'id' => $friend->id, 'amount' => '4']);

        $this->assertNotSame(407, $answer->getStatusCode(), 'a BD is not refused as a BD: ' . $answer->getContent());
        $this->assertTrue((bool) json_decode($answer->getContent(), true)['success'], (string) $answer->getContent());
        $this->assertGreaterThan(0, (int) DB::table('users')->where('id', $friend->id)->value('coin_balance'), 'the coins did not reach the receiver');
        $this->assertSame(1, DB::table('charges')->where('charger_type', 'host_agency')->where('charger_id', $agencyId)->count());
    }

    public function test_a_host_agency_owner_who_is_a_bd_sends_the_wallet_dollars_to_a_charge_agency(): void
    {
        $this->priceByConversion(ConvertRates::AGENT, 9000);
        $owner = $this->makeUser(['coin_balance' => 0, 'earnings_transfer_enabled' => 0, 'is_bd' => 1]);
        $agencyId = $this->insertAgency(['app_owner_id' => $owner->id, 'type' => 1, 'status' => 1, 'is_frozen' => 0, 'country_id' => $this->sharedCountryId()]);
        DB::table('users')->where('id', $owner->id)->update(['agency_id' => $agencyId]);
        AgencyWalletHelper::addBalance($agencyId, '100', 'agency_commission');
        $agentOwner = $this->makeUser(['coin_balance' => 0]);
        $charge = $this->insertAgency(['app_owner_id' => $agentOwner->id, 'type' => 2, 'status' => 1, 'is_frozen' => 0, 'coins' => 0, 'country_id' => $this->sharedCountryId()]);

        $answer = $this->answer('ChargeDollarForOwner', User::findOrFail($owner->id), ['type' => 'agency', 'id' => $charge, 'amount' => '4']);

        $this->assertNotSame(407, $answer->getStatusCode(), 'a BD is not refused as a BD: ' . $answer->getContent());
        $this->assertTrue((bool) json_decode($answer->getContent(), true)['success'], (string) $answer->getContent());
        $this->assertGreaterThan(0, (int) DB::table('agencies')->where('id', $charge)->value('coins'), 'the coins did not reach the charge agency');
    }

    public function test_a_charge_agency_owner_who_is_a_bd_sends_the_agency_coins_to_another_user_through_the_agency_door(): void
    {
        $owner = $this->makeUser(['coin_balance' => 0, 'earnings_transfer_enabled' => 0, 'is_bd' => 1]);
        $agencyId = $this->insertAgency(['app_owner_id' => $owner->id, 'type' => 2, 'status' => 1, 'is_frozen' => 0, 'coins' => 1000, 'country_id' => $this->sharedCountryId()]);
        $friend = $this->makeUser(['coin_balance' => 0]);

        $answer = $this->answer('chargeFromAgencyToAnother', User::findOrFail($owner->id), ['type' => 'user', 'id' => $friend->id, 'amount' => 300]);

        $this->assertNotSame(407, $answer->getStatusCode(), 'a BD is not refused as a BD: ' . $answer->getContent());
        $this->assertTrue((bool) json_decode($answer->getContent(), true)['success'], (string) $answer->getContent());
        $this->assertSame(700, (int) DB::table('agencies')->where('id', $agencyId)->value('coins'));
        $this->assertSame(300, (int) DB::table('users')->where('id', $friend->id)->value('coin_balance'));
    }
}
