<?php

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Entities\AgencyWallet;
use Modules\AgencyApp\Services\AgencyWalletHelper;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\PaymentGateways\Tests\Support\PricesByConversion;
use Modules\Wallet\Support\ConvertRates;

/**
 * Owner 11-21: the agency of hosts sends to its owner himself, as the host does. The app's agency wallet sends "to myself" through the agency
 * wallet's own call, POST agencies/charge_dollar_for_owner, type user, with his own id. This pins that call end to end: priced by the SELF percent
 * (not USER), cut from the agency's wallet by exactly the amount, and from nothing else - the owner's personal dollars (users_wallets, the host's
 * earnings) and his wallet log stay as they were. AgencyWalletWiringTest pins the same isolation for a send to another user only.
 */
class OwnerSelfChargeCutsOnlyTheAgencyWalletTest extends AgencyRegressionTestCase
{
    use PricesByConversion;

    private const SELF_RATE = 3000;

    private const USER_RATE = 7000;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['charges', 'settings', 'agency_wallets', 'agency_wallet_logs', 'personal_access_tokens'] as $t) {
            if (! Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }
        Http::fake();
        Cache::put('host_agency', 1);
        $this->putSetting('stop_charge', '0');
        $this->putSetting('withdraw_from_day', '1');
        $this->putSetting('withdraw_to_day', '31');
        $this->priceByConversion(ConvertRates::SELF, self::SELF_RATE);
        $this->priceByConversion(ConvertRates::USER, self::USER_RATE);
    }

    protected function tearDown(): void
    {
        DB::table('settings')->whereIn('key', [ConvertRates::key(ConvertRates::USER), ConvertRates::key(ConvertRates::SELF)])->delete();
        Cache::forget('all_settings');
        parent::tearDown();
    }

    private function putSetting(string $key, string $value): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'updated_at' => now(), 'created_at' => now()]);
        Cache::forget($key);
    }

    /** An agency owner: the agency's wallet holds $agencyUsd, and his own personal wallet holds unrelated money. */
    private function owner(float $agencyUsd): array
    {
        $owner = $this->makeUser(['coin_balance' => 0, 'earnings_transfer_enabled' => 0, 'is_bd' => 0]);
        $agencyId = $this->insertAgency([
            'app_owner_id' => $owner->id, 'type' => 1, 'status' => 1, 'is_frozen' => 0, 'country_id' => $this->sharedCountryId(),
        ]);
        DB::table('users')->where('id', $owner->id)->update(['agency_id' => $agencyId]);
        AgencyWalletHelper::addBalance($agencyId, (string) $agencyUsd, 'agency_commission');
        DB::table('users_wallets')->updateOrInsert(
            ['user_id' => $owner->id],
            ['balance' => 321.00, 'cut_amount' => 4.00, 'pending_amount' => 1.00, 'updated_at' => now(), 'created_at' => now()]
        );

        return [$owner->fresh(), $agencyId];
    }

    private function toMyself(User $owner, string $usd)
    {
        $token = $owner->createToken('qa')->plainTextToken;
        Cache::forget('latest_token_id_' . $owner->id);

        return $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/agencies/charge_dollar_for_owner', ['type' => 'user', 'id' => $owner->id, 'amount' => $usd]);
    }

    private function available(int $agencyId): float
    {
        return AgencyWalletHelper::available(AgencyWallet::where('agency_id', $agencyId)->firstOrFail());
    }

    public function test_to_himself_is_priced_self_and_cut_from_the_agency_wallet_only(): void
    {
        [$owner, $agencyId] = $this->owner(100);
        $personalBefore = (array) DB::table('users_wallets')->where('user_id', $owner->id)->first(['balance', 'cut_amount', 'pending_amount']);
        $logsBefore = DB::table('wallet_logs')->where('user_id', $owner->id)->count();

        $response = $this->toMyself($owner, '4');

        $response->assertOk();
        $this->assertTrue($response->json('success'), (string) $response->getContent());

        $self = (int) ConvertRates::coinsForUsd('4.00', ConvertRates::SELF)['coins'];
        $user = (int) ConvertRates::coinsForUsd('4.00', ConvertRates::USER)['coins'];
        $this->assertNotSame($self, $user, 'the two percents must price differently');
        $this->assertSame($self, (int) DB::table('users')->where('id', $owner->id)->value('coin_balance'), 'the owner to himself is SELF');

        $this->assertSame(96.0, $this->available($agencyId), 'the agency wallet loses exactly the 4 dollars');
        $payout = DB::table('agency_wallet_logs')->where('agency_id', $agencyId)->where('operation', 'payout')->get();
        $this->assertCount(1, $payout);
        $this->assertSame('host_agency_charge', $payout[0]->type);
        $this->assertSame($owner->id, (int) $payout[0]->related_id);

        $this->assertSame($personalBefore, (array) DB::table('users_wallets')->where('user_id', $owner->id)->first(['balance', 'cut_amount', 'pending_amount']), 'his personal dollars are not touched');
        $this->assertSame($logsBefore, DB::table('wallet_logs')->where('user_id', $owner->id)->count(), 'nothing is written to his personal wallet log');

        $this->assertSame(1, DB::table('charges')->where('user_id', $owner->id)->where('charger_type', 'host_agency')->count());
    }

    public function test_to_himself_over_the_agency_balance_is_refused_with_nothing_moved(): void
    {
        [$owner, $agencyId] = $this->owner(3);

        $response = $this->toMyself($owner, '4');

        $this->assertFalse($response->json('success'), 'his personal 321 dollars do not cover an agency send');
        $this->assertSame(3.0, $this->available($agencyId));
        $this->assertSame(0, (int) DB::table('users')->where('id', $owner->id)->value('coin_balance'));
        $this->assertSame('321.00', (string) DB::table('users_wallets')->where('user_id', $owner->id)->value('balance'));
        $this->assertSame(0, DB::table('charges')->where('user_id', $owner->id)->count());
    }
}
