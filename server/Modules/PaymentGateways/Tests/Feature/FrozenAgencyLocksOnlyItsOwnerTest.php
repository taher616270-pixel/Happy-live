<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\PaymentGateways\Helpers\ShippingAgencyHelper;
use Modules\PaymentGateways\Http\Controllers\Api\V1\ChargeController;
use Modules\PaymentGateways\Tests\Support\PricesByConversion;
use Modules\Wallet\Services\UserWalletService;
use Modules\Wallet\Support\ConvertRates;

/**
 * Owner decision 2026-11-13: a frozen agency locks its OWNER only; the hosts of the agency go on working. The guard of the charging screens
 * (ShippingAgencyHelper::assertOwnerNotFrozen) used to read every agency of any type and also the agency of the person himself (users.agency_id): a plain host in a
 * frozen host agency could not charge or send. It now locks the owner (and the manager seat, which mirrors the owner) of a frozen CHARGE agency (type 2), nobody else.
 */
final class FrozenAgencyLocksOnlyItsOwnerTest extends AgencyRegressionTestCase
{
    use PricesByConversion;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::put('host_agency', 1);
        $this->priceByConversion(ConvertRates::AGENT, 9000);
        // a host sends his own earnings to a user at the USER price: without one the send is refused ('no price') whatever the freeze says (mariam 11-21)
        $this->priceByConversion(ConvertRates::USER, 7000);
        foreach (['stop_charge' => '0', 'charge_user_to_agent' => '1'] as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'updated_at' => now(), 'created_at' => now()]);
        }
        DB::table('settings')->where('key', 'min_withdraw_shipping')->delete();
        Cache::forget('all_settings');
    }

    protected function tearDown(): void
    {
        DB::table('settings')->whereIn('key', ['stop_charge', 'charge_user_to_agent', ConvertRates::key(ConvertRates::AGENT), ConvertRates::key(ConvertRates::USER)])->delete();
        Cache::forget('all_settings');
        parent::tearDown();
    }

    private function agency(int $type, int $frozen, ?User $owner = null, bool $deleted = false): int
    {
        $owner ??= $this->makeUser();

        return $this->insertAgency([
            'app_owner_id' => $owner->id, 'type' => $type, 'status' => 1, 'is_frozen' => $frozen, 'coins' => 0, 'country_id' => $this->sharedCountryId(),
            'deleted_at' => $deleted ? now() : null,
        ]);
    }

    private function host(int $agencyId): User
    {
        $host = $this->makeUser(['coin_balance' => 0]);
        DB::table('users')->where('id', $host->id)->update(['agency_id' => $agencyId]);
        UserWalletService::storeTransaction($host->id, 'add', 100.0, 'user_transaction', 'qa_fixture_fund', [], 'qa_seed');
        DB::table('user_target_earnings')->insert([
            'user_id' => $host->id, 'earning_usd' => '100', 'agency_earning_usd' => '0', 'db' => '0', 'app_profit' => '0', 'cut_amount' => '0',
            'month' => (int) date('m'), 'year' => (int) date('Y'), 'is_paid' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $host->fresh();
    }

    private function refused(User $user): bool
    {
        try {
            ShippingAgencyHelper::assertOwnerNotFrozen($user);

            return false;
        } catch (\Exception $e) {
            $this->assertSame(__('paymentgateways::api_responses.frozen_agency_by_admin'), $e->getMessage());

            return true;
        }
    }

    public function test_a_host_of_a_frozen_host_agency_charges_a_charge_agency_as_usual(): void
    {
        $hostAgency = $this->agency(1, 1);
        $host = $this->host($hostAgency);
        $chargeAgency = $this->agency(2, 0);
        Auth::login($host);

        $this->assertFalse($this->refused($host));

        $request = Request::create('/', 'POST', ['to_id' => $chargeAgency, 'usd' => '5']);
        $request->setUserResolver(fn () => $host);
        $answer = app(ChargeController::class)->chargeToAgency($request);

        $this->assertSame(201, $answer->getStatusCode(), $answer->getContent());
        $this->assertGreaterThan(0, (int) DB::table('agencies')->where('id', $chargeAgency)->value('coins'));
    }

    public function test_an_owner_or_a_member_of_a_frozen_host_agency_is_not_locked_by_this_guard(): void
    {
        $owner = $this->makeUser();
        $hostAgency = $this->agency(1, 1, $owner);
        $member = $this->host($hostAgency);

        $this->assertFalse($this->refused($owner->fresh()), 'the owner of a frozen host agency is judged where he acts for it, not by the charge agency guard');
        $this->assertFalse($this->refused($member));
    }

    public function test_the_owner_of_a_frozen_charge_agency_is_refused_and_a_member_of_it_is_not(): void
    {
        $owner = $this->makeUser();
        $chargeAgency = $this->agency(2, 1, $owner);
        $member = $this->host($chargeAgency);

        $this->assertTrue($this->refused($owner->fresh()));
        $this->assertFalse($this->refused($member));

    }

    /** the four screens answer a frozen charge agency's owner in the API's own shape: 403 and the message of the freeze, nothing moved */
    private function assertFrozenAnswer(\Illuminate\Http\JsonResponse $answer): void
    {
        $this->assertSame(403, $answer->getStatusCode(), $answer->getContent());
        $body = $answer->getData(true);
        $this->assertFalse((bool) $body['success']);
        $this->assertSame(__('paymentgateways::api_responses.frozen_agency_by_admin'), $body['message']);
    }

    private function asOwnerOfFrozenChargeAgency(array $input): array
    {
        $owner = $this->makeUser(['coin_balance' => 0]);
        $this->agency(2, 1, $owner);
        UserWalletService::storeTransaction($owner->id, 'add', 100.0, 'user_transaction', 'qa_fixture_fund', [], 'qa_seed');
        $owner = $owner->fresh();
        Auth::login($owner);
        $request = Request::create('/', 'POST', $input);
        $request->setUserResolver(fn () => $owner);

        return [$owner, $request];
    }

    public function test_chargeToAgency_refuses_the_owner_of_a_frozen_charge_agency_in_the_api_shape(): void
    {
        [, $request] = $this->asOwnerOfFrozenChargeAgency(['to_id' => $this->agency(2, 0), 'usd' => '5']);

        $this->assertFrozenAnswer(app(ChargeController::class)->chargeToAgency($request));
    }

    public function test_sendMoneyFoeHost_refuses_the_owner_of_a_frozen_charge_agency_in_the_api_shape(): void
    {
        $receiver = $this->makeUser(['coin_balance' => 0]);
        [$owner, $request] = $this->asOwnerOfFrozenChargeAgency(['to_user_id' => $receiver->id, 'amount' => 10]);

        $this->assertFrozenAnswer(app(ChargeController::class)->sendMoneyFoeHost($request));
        $this->assertSame(0, (int) DB::table('users')->where('id', $receiver->id)->value('coin_balance'));
    }

    public function test_ChargeDollarForOwner_to_users_refuses_the_owner_of_a_frozen_charge_agency_in_the_api_shape(): void
    {
        $receiver = $this->makeUser(['coin_balance' => 0]);
        [, $request] = $this->asOwnerOfFrozenChargeAgency(['id' => $receiver->id, 'amount' => 5]);

        $this->assertFrozenAnswer(app(ChargeController::class)->ChargeDollarForOwner_to_users($request));
        $this->assertSame(0, (int) DB::table('users')->where('id', $receiver->id)->value('coin_balance'));
    }

    public function test_ChargeDollarForOwner_to_agency_refuses_the_owner_of_a_frozen_charge_agency_in_the_api_shape(): void
    {
        [, $request] = $this->asOwnerOfFrozenChargeAgency(['id' => $this->agency(2, 0), 'amount' => 5]);

        $this->assertFrozenAnswer(app(ChargeController::class)->ChargeDollarForOwner_to_agency($request));
    }

    /**
     * Owner decision 2026-11-13, kept here so nobody reads it as a hole: the freeze closes the owner's ROLE as an agency owner (the agency wallet), not the owner as
     * a user or a host. With his own personal earnings he goes on (chargeToUser answers 201); the agency wallet (chargeDollarForOwner) stays closed. The manager seat
     * mirrors the owner, so the same holds for it, and a charge agency's owner spending his own earnings is the same person-level act.
     */
    public function test_the_owner_of_a_frozen_host_agency_spends_his_own_earnings_but_not_the_agency_wallet(): void
    {
        $owner = $this->host($this->agency(1, 1));
        $agencyId = (int) DB::table('users')->where('id', $owner->id)->value('agency_id');
        DB::table('agencies')->where('id', $agencyId)->update(['app_owner_id' => $owner->id, 'agency_manger_id' => $owner->id]);
        \Modules\AgencyApp\Services\AgencyWalletHelper::addBalance($agencyId, '50', 'agency_commission');
        $other = $this->makeUser(['coin_balance' => 0]);
        Auth::login($owner->fresh());

        // his own earnings: charged to himself or to another user
        $own = Request::create('/', 'POST', ['type' => 'user', 'to_id' => $other->id, 'usd' => '4']);
        $own->setUserResolver(fn () => $owner->fresh());
        $this->assertSame(201, app(ChargeController::class)->chargeTo($own)->getStatusCode());

        // the agency wallet: closed by the freeze
        $wallet = Request::create('/', 'POST', ['id' => $other->id, 'amount' => 5]);
        $wallet->setUserResolver(fn () => $owner->fresh());
        $answer = app(ChargeController::class)->ChargeDollarForOwner_to_users($wallet);
        $this->assertSame(403, $answer->getStatusCode(), $answer->getContent());
        $this->assertFalse((bool) $answer->getData(true)['success']);
        $this->assertSame(__('paymentgateways::api_responses.frozen_agency'), $answer->getData(true)['message']);

        // the same for the agency wallet sent to a charge agency
        $toAgency = Request::create('/', 'POST', ['id' => $this->agency(2, 0), 'amount' => 5]);
        $toAgency->setUserResolver(fn () => $owner->fresh());
        $agencyAnswer = app(ChargeController::class)->ChargeDollarForOwner_to_agency($toAgency);
        $this->assertSame(403, $agencyAnswer->getStatusCode(), $agencyAnswer->getContent());
        $this->assertSame(__('paymentgateways::api_responses.frozen_agency'), $agencyAnswer->getData(true)['message']);
        $this->assertSame('50.00', bcadd((string) DB::table('agency_wallets')->where('agency_id', $agencyId)->value('balance'), '0', 2));
    }

    public function test_the_owner_of_a_charge_agency_that_is_not_frozen_or_is_deleted_is_not_refused(): void
    {
        $open = $this->makeUser();
        $this->agency(2, 0, $open);
        $gone = $this->makeUser();
        $this->agency(2, 1, $gone, true);

        $this->assertFalse($this->refused($open->fresh()));
        $this->assertFalse($this->refused($gone->fresh()));
    }
}
