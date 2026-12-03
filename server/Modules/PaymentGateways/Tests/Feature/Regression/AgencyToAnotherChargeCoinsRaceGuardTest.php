<?php

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use Modules\PaymentGateways\Tests\Support\PricesByConversion;
use Modules\Wallet\Support\ConvertRates;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use App\Models\User;
use Modules\PaymentGateways\Services\ChargeRepoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * LOW-6 - agencies.coins double-spend guard for agency-to-{user,agency} charges.
 *
 * Target:
 *   Modules/PaymentGateways/Services/ChargeRepoService.php::processUserCharge / processAgencyCharge
 *     (entered via chargeAgencyToAnother)
 *
 * The bug (pre-2026-08-31)
 * ------------------------
 * A shipping agency charges a user or another agency from its coins balance
 * (agencies.coins, unsigned). The 'user' branch has NO outer coins check at all;
 * both branches debited without a row lock or an under-lock re-check, so
 * concurrent charges both passed and double-spent — or drove the write into a
 * raw unsigned out-of-range DB error instead of a clean refusal.
 *
 * The fix
 * -------
 * processUserCharge locks the sender agency row (lockForUpdate) and re-checks
 * coins UNDER THE LOCK; processAgencyCharge locks both agency rows in a stable
 * id order (deadlock-free) and re-checks the sender's coins under the lock —
 * before any debit.
 *
 * Runs against real MySQL (see RegressionTestCase): lockForUpdate + unsigned coins.
 */
class AgencyToAnotherChargeCoinsRaceGuardTest extends AgencyRegressionTestCase
{
    use PricesByConversion;

    protected function setUp(): void
    {
        parent::setUp();

        if (!Schema::hasTable('charges')) {
            $this->markTestSkipped('required table `charges` missing in the test DB.');
        }

        // usd rate is only cosmetic here; pin it so no null/0-rate surprises.
        $this->priceByConversion(ConvertRates::USER, 1);
        $this->priceByConversion(ConvertRates::AGENT, 1);
    }

    protected function tearDown(): void
    {
        DB::table('settings')->whereIn('key', [ConvertRates::key(ConvertRates::USER), ConvertRates::key(ConvertRates::AGENT)])->delete();
        Cache::forget('all_settings');
        parent::tearDown();
    }

    /** @return array{0:User,1:int} [owner, shippingAgencyId] with coins == $coins */
    private function makeShippingAgencyOwner(int $coins): array
    {
        $owner = $this->makeUser(['coin_balance' => 0]);
        $agencyId = $this->insertAgency([
            'app_owner_id' => $owner->id,
            'type'         => 2,
            'status'       => 1,
            'is_frozen'    => 0,
            'coins'        => $coins,
            'country_id'   => $this->sharedCountryId(),
        ]);

        return [$owner->fresh(), $agencyId];
    }

    private function coins(int $agencyId): int
    {
        return (int) DB::table('agencies')->where('id', $agencyId)->value('coins');
    }

    private function coinBalance(int $userId): int
    {
        return (int) DB::table('users')->where('id', $userId)->value('coin_balance');
    }

    private function request(array $data): Request
    {
        $r = new Request();
        $r->merge($data);
        return $r;
    }

    // ---- user branch (no outer check -> under-lock re-check is the guard) ---

    public function test_legit_user_charge_debits_agency_and_credits_user(): void
    {
        [$owner, $agencyId] = $this->makeShippingAgencyOwner(100);
        $receiver = $this->makeUser(['coin_balance' => 0]);
        Auth::login($owner);

        app(ChargeRepoService::class)->chargeAgencyToAnother(
            $owner, $this->request(['type' => 'user', 'id' => $receiver->id, 'amount' => 100])
        );

        $this->assertSame(0, $this->coins($agencyId), 'Agency coins dropped by exactly the amount.');
        $this->assertSame(100, $this->coinBalance($receiver->id), 'User credited exactly the amount.');
    }

    public function test_user_charge_over_coins_is_refused_cleanly(): void
    {
        [$owner, $agencyId] = $this->makeShippingAgencyOwner(100);
        $receiver = $this->makeUser(['coin_balance' => 0]);
        Auth::login($owner);

        $service = app(ChargeRepoService::class);

        $threw = false;
        try {
            $service->chargeAgencyToAnother($owner, $this->request(['type' => 'user', 'id' => $receiver->id, 'amount' => 101]));
        } catch (\Throwable $e) {
            $threw = true;
            $this->assertStringContainsStringIgnoringCase('not enough', $e->getMessage(),
                'Over-spend must be a clean balance refusal, not a raw DB error.');
        }
        $this->assertTrue($threw, 'Charging more than the agency has must throw.');
        $this->assertSame(100, $this->coins($agencyId), 'Agency coins untouched on refusal.');
        $this->assertSame(0, $this->coinBalance($receiver->id), 'No coin_balance minted on refusal.');
    }

    public function test_repeated_user_charges_yield_exactly_one_success(): void
    {
        $x = 100;
        $attempts = 5;
        [$owner, $agencyId] = $this->makeShippingAgencyOwner($x);
        $receiver = $this->makeUser(['coin_balance' => 0]);
        Auth::login($owner);

        $service = app(ChargeRepoService::class);

        $successes = 0;
        for ($i = 0; $i < $attempts; $i++) {
            try {
                $service->chargeAgencyToAnother($owner, $this->request(['type' => 'user', 'id' => $receiver->id, 'amount' => $x]));
                $successes++;
            } catch (\Throwable $e) {
                // expected after the first
            }
            $this->assertGreaterThanOrEqual(0, $this->coins($agencyId),
                "Agency coins went negative on attempt {$i} — coins were minted.");
        }

        $this->assertSame(1, $successes, "Exactly one of {$attempts} charges may succeed.");
        $this->assertSame(0, $this->coins($agencyId));
        $this->assertSame($x, $this->coinBalance($receiver->id), 'User credited exactly once.');
    }

    // ---- agency branch -----------------------------------------------------

    public function test_legit_agency_charge_moves_coins_between_agencies(): void
    {
        [$owner, $senderAgencyId] = $this->makeShippingAgencyOwner(100);
        $receiverAgencyId = $this->insertAgency([
            'app_owner_id' => 0, 'type' => 2, 'status' => 1, 'is_frozen' => 0, 'coins' => 0, 'country_id' => $this->sharedCountryId(),
        ]);
        Auth::login($owner);

        app(ChargeRepoService::class)->chargeAgencyToAnother(
            $owner, $this->request(['type' => 'agency', 'id' => $receiverAgencyId, 'amount' => 100])
        );

        $this->assertSame(0, $this->coins($senderAgencyId), 'Sender agency debited exactly.');
        $this->assertSame(100, $this->coins($receiverAgencyId), 'Receiver agency credited exactly.');
    }

    public function test_agency_charge_over_coins_is_refused(): void
    {
        [$owner, $senderAgencyId] = $this->makeShippingAgencyOwner(100);
        $receiverAgencyId = $this->insertAgency([
            'app_owner_id' => 0, 'type' => 2, 'status' => 1, 'is_frozen' => 0, 'coins' => 0, 'country_id' => $this->sharedCountryId(),
        ]);
        Auth::login($owner);

        $threw = false;
        try {
            app(ChargeRepoService::class)->chargeAgencyToAnother(
                $owner, $this->request(['type' => 'agency', 'id' => $receiverAgencyId, 'amount' => 101])
            );
        } catch (\Throwable $e) {
            $threw = true;
        }
        $this->assertTrue($threw, 'Charging more than the agency has must throw.');
        $this->assertSame(100, $this->coins($senderAgencyId), 'Sender coins untouched on refusal.');
        $this->assertSame(0, $this->coins($receiverAgencyId), 'Receiver credited nothing on refusal.');
    }
}
