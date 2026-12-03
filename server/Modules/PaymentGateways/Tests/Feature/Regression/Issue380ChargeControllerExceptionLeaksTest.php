<?php

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use Modules\PaymentGateways\Tests\Support\PricesByConversion;
use Modules\Wallet\Support\ConvertRates;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\PaymentGateways\Services\ChargeRepoService;
use Modules\PaymentGateways\Http\Controllers\Api\V1\ChargeController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * meow-live-backend#380 (comprehensive exception-message-leak scan,
 * payments/wallet/withdrawal batch): three real leaks found in
 * ChargeController.php / ChargeRepoService.php, distinct from the deliberate,
 * safe control-flow messages the rest of this file already uses correctly
 * (see ChargeController::chargeFailedResponse()).
 *
 *  1. ChargeRepoService::chargeAgencyToAnother()'s 'agency' branch used
 *     findOrFail() for the receiver. Its default ModelNotFoundException
 *     message names the Eloquent model class ("No query results for model
 *     [Modules\PaymentGateways\Entities\ShippingAgency] 999999999") and the surrounding catch
 *     rewrapped it as `new Exception($e->getMessage())`, which both erased
 *     the exception's real class (defeating any later get_class() check) and
 *     forwarded the class-naming text straight into ChargeController's
 *     `Common::apiResponse(0, $e->getMessage())`.
 *  2. ChargeRepoService::chargeDollarForOwner_to_agency() had the identical
 *     rewrap-into-bare-Exception pattern around AgencyWalletHelper::adjustPaid(),
 *     which can throw a RuntimeException carrying an internal wallet-type
 *     invariant string ("Agency wallet is only available for a host agency
 *     (type=1)."), or any QueryException. The rewrap disguised either as the
 *     deliberate-safe message class and let it straight through.
 *  3. ChargeController::chargeTo()'s dispatcher (charge_to / type=agency)
 *     forwarded $e->getMessage() from anything call_user_func() escaped with,
 *     not just the safe fixed strings the dispatched methods throw themselves.
 *
 * The fix in all three follows the pattern ChargeController::sendMoneyFoeHost()
 * / chargeFailedResponse() already use: only a bare \Exception or
 * NotInfMoneyException is safe to echo back; anything else is logged and
 * answered with a generic message.
 */
class Issue380ChargeControllerExceptionLeaksTest extends AgencyRegressionTestCase
{
    use PricesByConversion;

    protected function setUp(): void
    {
        parent::setUp();

        if (!Schema::hasTable('charges')) {
            $this->markTestSkipped('required table `charges` missing in the test DB.');
        }

        $this->priceByConversion(ConvertRates::USER, 1);
        $this->priceByConversion(ConvertRates::AGENT, 1);
    }

    /** @return array{0:User,1:int} [owner, shippingAgencyId] */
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

    private function request(array $data): Request
    {
        $r = new Request();
        $r->merge($data);
        return $r;
    }

    // ---- (1) chargeAgencyToAnother: no ModelNotFoundException leak ---------

    public function test_charging_a_nonexistent_receiver_agency_throws_a_clean_message_not_a_model_not_found_leak(): void
    {
        [$owner] = $this->makeShippingAgencyOwner(100);
        Auth::login($owner);

        $threw = false;
        try {
            app(ChargeRepoService::class)->chargeAgencyToAnother(
                $owner,
                $this->request(['type' => 'agency', 'id' => 999999999, 'amount' => 1])
            );
        } catch (\Throwable $e) {
            $threw = true;
            $this->assertSame(
                \Exception::class,
                get_class($e),
                'must stay a bare Exception (the deliberate-safe-message marker), not a '
                . 'ModelNotFoundException or any rewrap that hides/changes its class.'
            );
            $this->assertSame(__('The receiving agency was not found.'), $e->getMessage());
            $this->assertStringNotContainsString(
                'No query results for model',
                $e->getMessage(),
                'the old findOrFail()-driven message named the Eloquent model class - that must never reach a user.'
            );
            $this->assertStringNotContainsString('ShippingAgency', $e->getMessage());
        }

        $this->assertTrue($threw, 'Charging a nonexistent receiver agency must throw.');
    }

    // ---- (2) chargeDollarForOwner_to_agency: internal wallet exception -----

    public function test_charge_dollar_for_owner_to_agency_hides_internal_wallet_exception_from_the_client(): void
    {
        $sensitiveMessage = 'Agency wallet is only available for a host agency (type=1).';

        $this->mock(ChargeRepoService::class, function ($mock) use ($sensitiveMessage) {
            $mock->shouldReceive('chargeDollarForOwner_to_agency')
                ->once()
                ->andThrow(new \RuntimeException($sensitiveMessage));
        });

        $receiverAgencyId = $this->insertAgency([
            'type' => 2, 'status' => 1, 'is_frozen' => 0, 'coins' => 0,
            'country_id' => $this->sharedCountryId(),
        ]);
        $user = $this->makeUser(['earnings_transfer_enabled' => 0, 'is_bd' => 0]);

        Log::spy();

        $request = $this->request(['type' => 'agency', 'id' => $receiverAgencyId, 'amount' => 10]);
        $request->setUserResolver(fn () => $user);
        Auth::login($user);

        $response = app(ChargeController::class)->ChargeDollarForOwner_to_agency($request);
        $body = json_decode($response->getContent(), true);

        $this->assertSame(400, $response->getStatusCode(), 'status code must be preserved (400)');
        $this->assertStringNotContainsString('type=1', $body['message']);
        $this->assertStringNotContainsString('host agency', $body['message']);
        $this->assertNotSame($sensitiveMessage, $body['message']);

        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(function (string $logged, array $context) use ($sensitiveMessage) {
                return $logged === 'ChargeDollarForOwner_to_agency: charge failed'
                    && ($context['error'] ?? null) === $sensitiveMessage;
            });
    }

    // ---- (3) chargeTo() dispatcher: anything but a safe Exception is hidden --

    public function test_charge_to_dispatcher_hides_an_unexpected_exception_from_the_dispatched_method(): void
    {
        $sensitiveMessage = 'SQLSTATE[HY000] marker-leak-do-not-show-the-user';

        $this->partialMock(ChargeController::class, function ($mock) use ($sensitiveMessage) {
            $mock->shouldReceive('chargeToAgency')
                ->once()
                ->andThrow(new \RuntimeException($sensitiveMessage));
        });

        $user = $this->makeUser(['earnings_transfer_enabled' => 0]);
        $token = $user->createToken('qa')->plainTextToken;
        Cache::forget('latest_token_id_' . $user->id);
        Cache::put('host_agency', 1);

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/agencies/charge_to', ['type' => 'agency', 'to_id' => 1, 'usd' => 1]);

        $body = $response->json();

        $this->assertStringNotContainsString($sensitiveMessage, $response->getContent());
        $this->assertNotSame($sensitiveMessage, $body['message']);
    }
}
