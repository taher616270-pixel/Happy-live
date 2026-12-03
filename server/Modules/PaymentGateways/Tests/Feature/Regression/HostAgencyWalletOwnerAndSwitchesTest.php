<?php

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\AgencyApp\Entities\AgencyWallet;
use Modules\AgencyApp\Services\AgencyWalletHelper;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\PaymentGateways\Tests\Support\PricesByConversion;
use Modules\Wallet\Support\ConvertRates;

/**
 * Mariam 11-21 (her review of the host agency wallet, moved into the module by fady): who can spend a host agency's wallet through
 * POST /api/agencies/charge_dollar_for_owner. Only the owner. The agency is read from the SENDER's users.agency_id,
 * so every host of the agency reaches the same agency row; app_owner_id is the only line between him and the wallet.
 */
final class HostAgencyWalletOwnerAndSwitchesTest extends AgencyRegressionTestCase
{
    use PricesByConversion;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Cache::put('host_agency', 1);
        foreach (['stop_charge' => '0', 'charge_user_to_self' => '1', 'charge_user_to_user' => '1', 'charge_user_to_agent' => '1'] as $k => $v) {
            $this->putSetting($k, $v);
        }
        $this->priceByConversion(ConvertRates::SELF, 3000);
        $this->priceByConversion(ConvertRates::USER, 7000);
        $this->priceByConversion(ConvertRates::AGENT, 9000);
    }

    private function putSetting(string $key, string $value): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'updated_at' => now(), 'created_at' => now()]);
        Cache::forget($key);
        Cache::forget('all_settings');
    }

    /** @return array{0: User, 1: int} the owner and his agency, whose wallet holds $usd */
    private function agency(float $usd = 100): array
    {
        $owner = $this->makeUser(['coin_balance' => 0, 'earnings_transfer_enabled' => 0, 'is_bd' => 0]);
        $agencyId = $this->insertAgency(['app_owner_id' => $owner->id, 'type' => 1, 'status' => 1, 'is_frozen' => 0, 'country_id' => $this->sharedCountryId()]);
        DB::table('users')->where('id', $owner->id)->update(['agency_id' => $agencyId]);
        AgencyWalletHelper::addBalance($agencyId, (string) $usd, 'agency_commission');

        return [$owner->fresh(), $agencyId];
    }

    private function member(int $agencyId): User
    {
        $m = $this->makeUser(['coin_balance' => 0, 'earnings_transfer_enabled' => 0, 'is_bd' => 0]);
        DB::table('users')->where('id', $m->id)->update(['agency_id' => $agencyId]);

        return $m->fresh();
    }

    private function send(User $as, array $body)
    {
        $token = $as->createToken('qa')->plainTextToken;
        Cache::forget('latest_token_id_' . $as->id);
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer ' . $token)->postJson('/api/agencies/charge_dollar_for_owner', $body);
    }

    private function available(int $agencyId): float
    {
        return AgencyWalletHelper::available(AgencyWallet::where('agency_id', $agencyId)->firstOrFail());
    }

    private function assertNothingMoved(int $agencyId, float $was, array $users, string $why): void
    {
        $this->assertSame($was, $this->available($agencyId), $why . ': the agency wallet');
        $this->assertSame(0, DB::table('agency_wallet_logs')->where('agency_id', $agencyId)->where('operation', 'payout')->count(), $why . ': no payout line');
        $this->assertSame(0, (int) DB::table('users')->whereIn('id', array_map(fn (User $u) => $u->id, $users))->sum('coin_balance'), $why . ': no coins');
        $this->assertSame(0, DB::table('charges')->where('charger_type', 'host_agency')->where('charger_id', $agencyId)->count(), $why . ': no charge row');
    }

    public function test_control_the_owner_sends_to_himself(): void
    {
        [$owner, $agencyId] = $this->agency();
        $r = $this->send($owner, ['type' => 'user', 'id' => $owner->id, 'amount' => '4']);
        $this->assertTrue((bool) $r->json('success'), (string) $r->getContent());
        $this->assertSame(96.0, $this->available($agencyId));
    }

    public function test_a_host_of_the_agency_cannot_send_its_wallet_to_himself(): void
    {
        [, $agencyId] = $this->agency();
        $host = $this->member($agencyId);

        $r = $this->send($host, ['type' => 'user', 'id' => $host->id, 'amount' => '4']);

        $this->assertFalse((bool) $r->json('success'), (string) $r->getContent());
        $this->assertNothingMoved($agencyId, 100.0, [$host], 'a host to himself');
    }

    public function test_a_host_of_the_agency_cannot_send_its_wallet_to_another_user(): void
    {
        [, $agencyId] = $this->agency();
        $host = $this->member($agencyId);
        $friend = $this->makeUser(['coin_balance' => 0]);

        $r = $this->send($host, ['type' => 'user', 'id' => $friend->id, 'amount' => '4']);

        $this->assertFalse((bool) $r->json('success'), (string) $r->getContent());
        $this->assertNothingMoved($agencyId, 100.0, [$host, $friend], 'a host to a friend');
    }

    public function test_a_host_of_the_agency_cannot_send_its_wallet_to_a_charge_agency(): void
    {
        [, $agencyId] = $this->agency();
        $host = $this->member($agencyId);
        $agentOwner = $this->makeUser(['coin_balance' => 0]);
        $charge = $this->insertAgency(['app_owner_id' => $agentOwner->id, 'type' => 2, 'status' => 1, 'is_frozen' => 0, 'coins' => 0, 'country_id' => $this->sharedCountryId()]);

        $r = $this->send($host, ['type' => 'agency', 'id' => $charge, 'amount' => '4']);

        $this->assertFalse((bool) $r->json('success'), (string) $r->getContent());
        $this->assertSame(100.0, $this->available($agencyId));
        $this->assertSame(0, (int) DB::table('agencies')->where('id', $charge)->value('coins'));
    }

    public function test_a_stranger_naming_the_agency_in_the_body_moves_nothing(): void
    {
        [, $agencyId] = $this->agency();
        $stranger = $this->makeUser(['coin_balance' => 0]);

        $r = $this->send($stranger, ['type' => 'user', 'id' => $stranger->id, 'amount' => '4', 'agency_id' => $agencyId, 'agency' => $agencyId]);

        $this->assertFalse((bool) $r->json('success'), (string) $r->getContent());
        $this->assertNothingMoved($agencyId, 100.0, [$stranger], 'a stranger');
    }

    public function test_the_owner_of_another_agency_who_is_a_host_here_cannot_send_this_wallet(): void
    {
        [, $agencyA] = $this->agency();
        [$ownerB] = $this->agency();
        DB::table('users')->where('id', $ownerB->id)->update(['agency_id' => $agencyA]);

        $r = $this->send($ownerB->fresh(), ['type' => 'user', 'id' => $ownerB->id, 'amount' => '4']);

        $this->assertFalse((bool) $r->json('success'), (string) $r->getContent());
        $this->assertSame(100.0, $this->available($agencyA));
    }

    /** the admin's switch "send to myself" is off: the host's own wallet (chargeToUser) and the BD wallet refuse; the agency wallet must too */
    public function test_the_self_switch_off_closes_the_agency_wallet_send_to_himself(): void
    {
        [$owner, $agencyId] = $this->agency();
        $this->putSetting('charge_user_to_self', '0');

        $r = $this->send($owner, ['type' => 'user', 'id' => $owner->id, 'amount' => '4']);

        $this->assertFalse((bool) $r->json('success'), 'switch off, yet: ' . $r->getContent());
        $this->assertNothingMoved($agencyId, 100.0, [$owner], 'self switch off');
    }

    public function test_the_user_switch_off_closes_the_agency_wallet_send_to_a_user(): void
    {
        [$owner, $agencyId] = $this->agency();
        $friend = $this->makeUser(['coin_balance' => 0]);
        $this->putSetting('charge_user_to_user', '0');

        $r = $this->send($owner, ['type' => 'user', 'id' => $friend->id, 'amount' => '4']);

        $this->assertFalse((bool) $r->json('success'), 'switch off, yet: ' . $r->getContent());
        $this->assertNothingMoved($agencyId, 100.0, [$friend], 'user switch off');
    }

    public function test_the_agent_switch_off_closes_the_agency_wallet_send_to_a_charge_agency(): void
    {
        [$owner, $agencyId] = $this->agency();
        $agentOwner = $this->makeUser(['coin_balance' => 0]);
        $charge = $this->insertAgency(['app_owner_id' => $agentOwner->id, 'type' => 2, 'status' => 1, 'is_frozen' => 0, 'coins' => 0, 'country_id' => $this->sharedCountryId()]);
        $this->putSetting('charge_user_to_agent', '0');

        $r = $this->send($owner, ['type' => 'agency', 'id' => $charge, 'amount' => '4']);

        $this->assertFalse((bool) $r->json('success'), 'switch off, yet: ' . $r->getContent());
        $this->assertSame(100.0, $this->available($agencyId));
    }

    /**
     * Question 3 of the review: what SELF buys cannot leave him through the charging agent's send. A host agency owner who is also a charging agent (owner 11-18:
     * allowed) sends the agency's dollars to himself at SELF; the charging-agent send (charge_co_for_users) spends his CHARGE AGENCY's coins only (owner 11-21, a
     * wallet spends its own balance), so the SELF-priced coins of his own stay with him and the friend gets nothing from an empty charge agency.
     */
    public function test_self_priced_coins_cannot_leave_through_the_charging_agent_send(): void
    {
        [$owner, $agencyId] = $this->agency();
        $chargeAgency = $this->insertAgency(['app_owner_id' => $owner->id, 'type' => 2, 'status' => 1, 'is_frozen' => 0, 'coins' => 0, 'country_id' => $this->sharedCountryId()]);
        $friend = $this->makeUser(['coin_balance' => 0]);

        $r = $this->send($owner, ['type' => 'user', 'id' => $owner->id, 'amount' => '4']);
        $this->assertTrue((bool) $r->json('success'), (string) $r->getContent());
        $self = (int) DB::table('users')->where('id', $owner->id)->value('coin_balance');
        $this->assertSame((int) ConvertRates::coinsForUsd('4.00', ConvertRates::SELF)['coins'], $self);

        $token = $owner->createToken('qa2')->plainTextToken;
        Cache::forget('latest_token_id_' . $owner->id);
        $this->app['auth']->forgetGuards();
        $s = $this->withHeader('Authorization', 'Bearer ' . $token)->postJson('/api/agencies/charge_co_for_users', ['to_user_id' => $friend->id, 'amount' => (string) $self]);

        $this->assertFalse((bool) $s->json('success'), 'the charge agency is empty: ' . $s->getContent());
        $this->assertSame(0, (int) DB::table('users')->where('id', $friend->id)->value('coin_balance'), 'the friend gets none of the SELF-priced coins');
        $this->assertSame($self, (int) DB::table('users')->where('id', $owner->id)->value('coin_balance'), 'they stay his');
        $this->assertSame(0, (int) DB::table('agencies')->where('id', $chargeAgency)->value('coins'));
    }
}
