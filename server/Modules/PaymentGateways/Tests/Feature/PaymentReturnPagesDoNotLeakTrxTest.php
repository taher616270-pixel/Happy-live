<?php

namespace Modules\PaymentGateways\Tests\Feature;

use Modules\PaymentGateways\Entities\Coin;
use Modules\Wallet\Entities\CoinLog;
use Modules\PaymentGateways\Entities\PaymentCoin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * meow-live-backend#679: the gateways' browser-return endpoints
 * are public (a browser redirect cannot carry a token) and take an
 * enumerable coin_log id. They answered that order's trx - on the card path
 * the Stripe session id - to anyone. They must answer a state, never the trx.
 */
class PaymentReturnPagesDoNotLeakTrxTest extends TestCase
{
    use DatabaseTransactions;

    private const SECRET_TRX = 'cs_live_SECRET_SESSION_679';

    private function order(string $method): CoinLog
    {
        $gateway = PaymentCoin::updateOrCreate(['type' => 'strip', 'package_type' => 'user'], ['title' => $method, 'status' => 1]);
        $coin    = Coin::create(['usd' => 1, 'coin' => 100, 'payment_gateway_id' => $gateway->id]);

        return CoinLog::query()->create([
            'coin_id' => $coin->id, 'paid_usd' => '1.0000', 'user_id' => User::factory()->create()->id,
            'obtained_coins' => 100, 'method' => $method, 'trx' => self::SECRET_TRX, 'status' => 0,
        ]);
    }

    public function test_stripe_success_without_auth_does_not_leak_trx_of_any_order(): void
    {
        $order = $this->order('card');

        $response = $this->getJson('/api/payment/success?orderId=' . $order->id);

        $response->assertOk();
        $this->assertStringNotContainsString(self::SECRET_TRX, $response->getContent());
        $this->assertArrayNotHasKey('trx', $response->json());
    }

    public function test_stripe_success_answers_the_same_for_a_real_and_a_missing_order(): void
    {
        $order = $this->order('card');

        $real    = $this->getJson('/api/payment/success?orderId=' . $order->id);
        $missing = $this->getJson('/api/payment/success?orderId=999999999');

        $this->assertSame($real->getStatusCode(), $missing->getStatusCode());
        $this->assertSame($real->json(), $missing->json(), 'no order-existence oracle');
    }

    public function test_stripe_success_does_not_settle_or_change_the_order(): void
    {
        $order = $this->order('card');

        $this->getJson('/api/payment/success?orderId=' . $order->id)->assertOk();

        $this->assertSame(0, (int) $order->fresh()->status);
    }

    public function test_paypal_return_and_cancel_do_not_leak_trx(): void
    {
        Cache::flush();
        $order = $this->order('paypal');

        Http::fake([
            '*/v1/oauth2/token' => Http::response(['access_token' => 't']),
            '*/v2/checkout/orders/*' => Http::response(['status' => 'PENDING']),
        ]);

        foreach (['paypal-return', 'paypal-cancel'] as $path) {
            $response = $this->getJson("/api/$path/" . $order->id);
            $this->assertStringNotContainsString(self::SECRET_TRX, $response->getContent(), $path);
            $this->assertArrayNotHasKey('trx', $response->json() ?? [], $path);
        }

        // a failed lookup is the other branch that echoed trx
        Http::fake([
            '*/v1/oauth2/token' => Http::response(['access_token' => 't']),
            '*/v2/checkout/orders/*' => Http::response([], 500),
        ]);
        $response = $this->getJson('/api/paypal-return/' . $order->id);
        $this->assertStringNotContainsString(self::SECRET_TRX, $response->getContent());
    }

    public function test_codapay_return_does_not_leak_trx(): void
    {
        $order = $this->order('codapay');

        Http::fake(['*' => Http::response(['paymentResult' => ['profile' => ['entry' => [['key' => 'status', 'value' => 'success']]]]])]);

        // the link Codapay is sent back to carries the token of the order: without it the page is a 404 and proves nothing
        $response = $this->getJson(\Modules\PaymentCodapay\Services\CodapayService::redirect_if_payment_success($order->id, 'EG'));
        $response->assertOk();

        $this->assertStringNotContainsString(self::SECRET_TRX, $response->getContent());
        $this->assertArrayNotHasKey('trx', $response->json() ?? []);
    }
}
