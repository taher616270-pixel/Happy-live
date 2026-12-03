<?php

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use Modules\PaymentGateways\Entities\Coin;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;

/**
 * The Google Pay confirm route (POST /api/google-pay-purchased):
 *
 * (1) THE ONLY QUESTION GOES TO GOOGLE. The old middle server (a verifier that was not ours) is gone: the purchase is read at Google with the customer's
 * own service account. Whatever an old settings row, an old config key or an old .env value still says, no request goes to any address but Google's two.
 *
 * (2) SWALLOWED STATUS CODE. Every failure branch called Common::apiResponse(0, $message, 402) - apiResponse's signature is
 * (success, message, data, statusCode, ...), so 402 landed in the $data argument while the real HTTP status silently defaulted to 422. The status
 * that ships is a real 409 for a purchase already credited to this account.
 */
class GooglePayConfirmSourceAndStatusTest extends RegressionTestCase
{
    use \Tests\Concerns\FakesGooglePlay;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['coin_logs', 'coins'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in meow_qa_test.");
            }
        }
    }

    /** RED before the change: the purchase check was posted to the url the settings (or the env) named. */
    public function test_a_purchase_is_checked_at_google_only_whatever_an_old_url_setting_says(): void
    {
        config([
            'app.payment_url' => 'https://env-configured.invalid',
            'app.node_server_name' => 'env-server-key',
            'googlePay.payment_url' => 'https://panel-configured.invalid',
            'googlePay.node_server_name' => 'panel-server-key',
        ]);
        \Illuminate\Support\Facades\DB::table('settings')->updateOrInsert(['key' => 'google_pay_payment_url'], ['value' => 'https://panel-configured.invalid']);
        $this->configureGoogle();
        $this->fakeGoogle(null, 400);

        $user = $this->makeUser();
        Sanctum::actingAs($user);

        $this->postJson('/api/google-pay-purchased', ['productId' => 1, 'purchaseToken' => 'qa-token']);

        $this->assertNotSame([], $this->googleCalls(), 'the check was made');
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '.invalid'));
        Http::assertNotSent(fn ($request) => isset($request['serverKey']));
        foreach ($this->googleCalls() as [, $url]) {
            $this->assertContains(parse_url($url, PHP_URL_HOST), ['oauth2.googleapis.com', 'androidpublisher.googleapis.com'], $url);
        }
    }

    /**
     * RED before the original fix: the
     * response's real HTTP status was 422 (the apiResponse() default for
     * success=false) with the body's data field holding the literal integer
     * 402 - never a 402 status.
     *
     * The fix itself later settled on 409, not 402 (GooglePaymentController::
     * purchasedFour(), "already processed" branch): 402 is not one of the
     * cases app/lib/src/core/network/network_exceptions.dart switches on, so
     * a real 402 status would still show the user a generic error instead of
     * the intended message - 409 (Conflict) is, and matches the same
     * "already processed" shape AuthService's own duplicate-purchase guards
     * use elsewhere. This test's name/original title is kept for the issue
     * history; the assertion below is what the argument-order fix actually
     * ships today. The point pinned either way is unchanged: the status
     * Common::apiResponse()'s fourth argument carries must be the real HTTP
     * status, never a value leaked into the response body.
     */
    public function test_an_already_processed_purchase_answers_with_a_real_409_status(): void
    {
        $this->configureGoogle();

        $gatewayId = \Illuminate\Support\Facades\DB::table('payment_gateways')->insertGetId([
            'title' => 'QA-PG', 'photo' => 'x.png', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $coin = Coin::create(['coin' => 100, 'usd' => 1, 'status' => 1, 'payment_gateway_id' => $gatewayId]);
        $user = $this->makeUser();

        // Pre-claim the exact gateway reference the fake verification below
        // will return, so makePayment() takes the "already processed" branch
        // deterministically (unique `trx` collision), matching a real
        // duplicate delivery of the same Google order.
        \Modules\Wallet\Entities\CoinLog::create([
            'obtained_coins' => $coin->coin,
            'user_id'        => $user->id,
            'user_type'      => \App\Models\User::class,
            'method'         => 'google_pay',
            'donor_id'       => 0,
            'donor_type'     => 0,
            'status'         => 1,
            'trx'            => 'qa-order-already-processed',
            'paid_usd'       => $coin->usd,
        ]);

        $this->fakeGoogle(['orderId' => 'qa-order-already-processed', 'productId' => (string) $coin->id, 'purchaseState' => 0]);   // the answer carries what the decision needs

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/google-pay-purchased', [
            'productId'     => $coin->id,
            'purchaseToken' => 'qa-token',
        ]);

        $response->assertStatus(409);
        $body = $response->json();
        $this->assertNotSame(409, $body['data'] ?? null, 'The 409 must be the real HTTP status, not a value leaked into the response body.');
    }
}
