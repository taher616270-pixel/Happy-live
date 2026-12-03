<?php

namespace Modules\PaymentGateways\Tests\Feature\Security;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Modules\PaymentGateways\Entities\Coin;
use Modules\PaymentGateways\Entities\PaymentCoin;
use Modules\PaymentGateways\Services\GatewayRegistry;
use Modules\PaymentGateways\Support\GatewayDriver;
use Modules\PaymentGateways\Support\PurchasesAnswer;
use Modules\Wallet\Entities\CoinLog;
use Tests\TestCase;

/**
 * Adversarial money tests of payment_gateways. Every test states the SAFE behaviour of a gateway callback or a purchase.
 */
class GatewayMoneyRefusalsTest extends TestCase
{
    use \Tests\Concerns\FakesGooglePlay;
    use DatabaseTransactions;
    // a test about a gateway add-on is judged where that add-on is installed and on, and says so where it is not
    use \Modules\PaymentGateways\Tests\Support\RequiresFeatures;

    private const CODA_IP = '54.251.135.133';

    private function user(int $balance = 0): User
    {
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class, \App\Http\Middleware\GeneralBanMiddleware::class]);

        return User::factory()->create(['coin_balance' => $balance]);
    }

    private function balance(User $u): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value('coin_balance');
    }

    private function pending(User $u, string $method, int $coins = 1000): CoinLog
    {
        return CoinLog::create([
            'obtained_coins' => $coins, 'user_id' => $u->id, 'user_type' => User::class, 'method' => $method,
            'donor_id' => 0, 'donor_type' => 0, 'status' => 0, 'trx' => (string) random_int(100000000000, 999999999999), 'paid_usd' => $coins / 100,
        ]);
    }

    private function coda(CoinLog $o, string $txn, string $code, ?string $key = null)
    {
        $key ??= (string) config('codapay.api_key');
        $sum = md5($txn . $key . $o->id . $code);

        return $this->withServerVariables(['REMOTE_ADDR' => self::CODA_IP])
            ->getJson('/api/codapay-callback?' . http_build_query(['TxnId' => $txn, 'OrderId' => $o->id, 'TotalPrice' => '10', 'ResultCode' => $code, 'Checksum' => $sum]));
    }

    // F1 Codapay: a signed decline after a paid delivery re-opens the order, then a replayed signed success credits again.
    public function test_f1_codapay_decline_after_payment_does_not_reopen_a_paid_order(): void
    {
        $this->requireFeatures('PaymentCodapay');
        config(['codapay.api_key' => 'coda-secret']);
        $u = $this->user(0);
        $o = $this->pending($u, 'codapay', 1000);

        $this->coda($o, 'T-1', '0')->assertOk();
        $this->assertSame(1000, $this->balance($u));

        $this->coda($o, 'T-2', '1');            // a later attempt for the same OrderId was declined
        $this->assertSame(1, (int) DB::table('coin_logs')->where('id', $o->id)->value('status'), 'a paid order stays paid');

        $this->coda($o, 'T-1', '0');            // the first (signed, replayable) success arrives again
        $this->assertSame(1000, $this->balance($u), 'one order, one credit');
    }

    // F1b the same chain, judged on the money only: decline then replayed signed success = a second credit of one order.
    public function test_f1b_replayed_codapay_success_after_a_decline_credits_once(): void
    {
        $this->requireFeatures('PaymentCodapay');
        config(['codapay.api_key' => 'coda-secret']);
        $u = $this->user(0);
        $o = $this->pending($u, 'codapay', 1000);

        $this->coda($o, 'T-1', '0');
        $this->coda($o, 'T-2', '1');
        $this->coda($o, 'T-1', '0');

        $this->assertSame(1000, $this->balance($u), 'one order, one credit');
    }

    // F2 Codapay: the decline branch has no method scope, so a Codapay callback rewrites an order of another gateway.
    public function test_f2_codapay_decline_cannot_touch_another_gateways_order(): void
    {
        config(['codapay.api_key' => 'coda-secret']);
        $u = $this->user(0);
        $o = $this->pending($u, 'strip', 1000);

        $this->coda($o, 'T-X', '1');

        $this->assertSame(0, (int) DB::table('coin_logs')->where('id', $o->id)->value('status'), 'a Codapay decline is only about Codapay orders');
        $this->assertNotSame('T-X', (string) DB::table('coin_logs')->where('id', $o->id)->value('trx'));
    }

    // F3 Codapay: an unset api_key makes the checksum computable by anyone; the callback must refuse to verify against nothing.
    public function test_f3_codapay_refuses_to_verify_against_an_empty_secret(): void
    {
        config(['codapay.api_key' => '']);
        $u = $this->user(0);
        $o = $this->pending($u, 'codapay', 1000);

        $this->coda($o, 'FORGED', '0', '');

        $this->assertSame(0, $this->balance($u), 'no secret configured = no callback accepted');
    }

    // F4 Google Play: the receipt product id is used as a coins.id with no check that the pack is a Google pack sold to users.
    public function test_f4_google_play_receipt_cannot_credit_another_gateways_or_agency_pack(): void
    {
        $this->configureGoogle(['googlePay.require_account_binding' => true]);
        $u = $this->user(0);
        Sanctum::actingAs($u);

        foreach (['strip' => 'user'] as $type => $packageType) {
            $gw = PaymentCoin::firstOrCreate(['type' => $type, 'package_type' => $packageType], ['title' => $type . uniqid(), 'status' => 1]);
            $coin = Coin::create(['usd' => 1, 'coin' => 7777, 'status' => 1, 'payment_gateway_id' => $gw->id]);
            $this->fakeGoogle(['orderId' => 'GPA.' . $type, 'productId' => (string) $coin->id, 'purchaseState' => 0, 'obfuscatedExternalAccountId' => \Modules\PaymentGooglePlay\Support\GoogleAccountBinding::for($u->id)]);

            $this->postJson('/api/google-pay-purchased', ['productId' => $coin->id, 'purchaseToken' => 't-' . $type]);
        }

        $this->assertSame(0, $this->balance($u), 'only a Google Play pack sold to users is creditable by a Google receipt');
    }

    // F4b (each case alone: Http::fake keeps the first stub): the receipt product id is used as a coins.id with no check that the pack is a Google pack sold to users.
    public function test_f4b_google_play_receipt_cannot_credit_an_agency_pack_of_its_own_gateway(): void
    {
        $this->configureGoogle(['googlePay.require_account_binding' => true]);
        $u = $this->user(0);
        Sanctum::actingAs($u);

        foreach (['google_pay' => 'shipping_agency'] as $type => $packageType) {
            $gw = PaymentCoin::firstOrCreate(['type' => $type, 'package_type' => $packageType], ['title' => $type . uniqid(), 'status' => 1]);
            $coin = Coin::create(['usd' => 1, 'coin' => 7777, 'status' => 1, 'payment_gateway_id' => $gw->id]);
            $this->fakeGoogle(['orderId' => 'GPA.' . $type, 'productId' => (string) $coin->id, 'purchaseState' => 0, 'obfuscatedExternalAccountId' => \Modules\PaymentGooglePlay\Support\GoogleAccountBinding::for($u->id)]);

            $this->postJson('/api/google-pay-purchased', ['productId' => $coin->id, 'purchaseToken' => 't-' . $type]);
        }

        $this->assertSame(0, $this->balance($u), 'only a Google Play pack sold to users is creditable by a Google receipt');
    }

    // F5b the gateway is offered but starts nothing (begin() = null): the order written first is removed.
    public function test_f5b_a_gateway_that_starts_nothing_leaves_no_pending_order(): void
    {
        $this->app->make(GatewayRegistry::class)->register(new class extends GatewayDriver {
            public function type(): string { return 'zz_nobegin'; }
            public function addon(): string { return 'payment_gateways'; }
        });
        $gw = PaymentCoin::create(['type' => 'zz_nobegin', 'package_type' => 'user', 'title' => 'n' . uniqid(), 'status' => 1]);
        $coin = Coin::create(['usd' => 5, 'coin' => 500, 'status' => 1, 'payment_gateway_id' => $gw->id]);
        $u = $this->user(0);
        Sanctum::actingAs($u);

        $this->postJson('/api/coins/buyCoins', ['coin_id' => $coin->id])->assertStatus(400);

        $this->assertSame(0, DB::table('coin_logs')->where('user_id', $u->id)->count());
    }

    // F5 buyCoins: a gateway that is not offered (begin() = null) still gets a pending order written before the refusal.
    public function test_f5_buy_coins_on_an_unoffered_gateway_leaves_no_pending_order(): void
    {
        $this->app->make(GatewayRegistry::class)->register(new class extends GatewayDriver {
            public function type(): string { return 'zz_unoffered'; }
            public function addon(): string { return 'payment_gateways'; }
            public function offered(): bool { return false; }
        });
        $gw = PaymentCoin::create(['type' => 'zz_unoffered', 'package_type' => 'user', 'title' => 'u' . uniqid(), 'status' => 1]);
        $coin = Coin::create(['usd' => 5, 'coin' => 500, 'status' => 1, 'payment_gateway_id' => $gw->id]);
        $u = $this->user(0);
        Sanctum::actingAs($u);

        $this->postJson('/api/coins/buyCoins', ['coin_id' => $coin->id])->assertStatus(400);

        $this->assertSame(0, DB::table('coin_logs')->where('user_id', $u->id)->count(), 'a refused purchase leaves no order');
    }

    // F6 buyCoins: a package of a gateway switched OFF in the panel (payment_coins.status = 0) is hidden from the list but still sold by id.
    public function test_f6_buy_coins_refuses_a_package_of_a_gateway_that_is_off(): void
    {
        $this->app->make(GatewayRegistry::class)->register(new class extends GatewayDriver {
            public function type(): string { return 'zz_off'; }
            public function addon(): string { return 'payment_gateways'; }
            public function begin(Request $request, Coin $coin, CoinLog $order, \Illuminate\Database\Eloquent\Model $payer): mixed
            {
                return \App\Helpers\Common::apiResponse(true, 'ok', 'https://pay.example/x', 200);
            }
        });
        $gw = PaymentCoin::create(['type' => 'zz_off', 'package_type' => 'user', 'title' => 'o' . uniqid(), 'status' => 0]);
        $coin = Coin::create(['usd' => 5, 'coin' => 500, 'status' => 1, 'payment_gateway_id' => $gw->id]);
        $u = $this->user(0);
        Sanctum::actingAs($u);

        $this->postJson('/api/coins/buyCoins', ['coin_id' => $coin->id])->assertStatus(400);
        $this->assertSame(0, DB::table('coin_logs')->where('user_id', $u->id)->count());
    }

    // F7 NowPayments: a signed "finished" IPN delivers the pack it names, once (it used to mark the order paid and deliver nothing).
    public function test_f7_nowpayments_finished_ipn_delivers_the_pack_once(): void
    {
        $this->requireFeatures('PaymentNowPayments');
        config(['services.now_payments.ipn_secret' => 'ipn-secret']);
        $u = $this->user(0);
        $o = $this->pending($u, 'nowpayments', 1000);   // 1000 coins for 10 USD
        DB::table('nowpayments_orders')->insert([
            'payment_id' => 'np-1', 'pay_currency' => 'btc', 'pay_amount' => 1, 'price_amount' => 10, 'price_currency' => 'usd',
            'payment_status' => 'waiting', 'order_id' => (string) $o->id, 'invoice_url' => 'https://x', 'user_id' => $u->id, 'pay_address' => '', 'amount_received' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $body = ['payment_status' => 'finished', 'order_id' => (string) $o->id, 'price_amount' => 10, 'price_currency' => 'usd', 'pay_currency' => 'btc', 'invoice_id' => 'np-1'];
        ksort($body);
        $sig = hash_hmac('sha512', json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'ipn-secret');

        $this->postJson('/api/now-payments-callback', $body, ['x-nowpayments-sig' => $sig])->assertOk();
        $this->postJson('/api/now-payments-callback', $body, ['x-nowpayments-sig' => $sig])->assertOk();

        $this->assertSame(1000, $this->balance($u), 'delivered once, however many times it is sent');
        $this->assertSame('finished', DB::table('nowpayments_orders')->where('payment_id', 'np-1')->value('payment_status'));
        $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $u->id)->where('idempotency_key', 'gateway:' . $o->id)->count());
    }

    // F8 PurchasesAnswer: the finance total counts unpaid orders, and an agency purchase matches the USER with the same id.
    public function test_f8_purchases_total_counts_only_paid_orders_of_the_scoped_users(): void
    {
        $u = $this->user(0);
        $log = $this->pending($u, 'strip', 4242);
        $from = Carbon::now()->subMinute();
        $to = Carbon::now()->addMinute();

        $this->assertSame(0.0, PurchasesAnswer::totalCoins($from, $to, fn ($q) => $q->whereKey($u->id)), 'a pending order is not a purchase');

        $log->update(['status' => 1, 'user_type' => \Modules\PaymentGateways\Entities\ShippingAgency::class]);
        $this->assertSame(0.0, PurchasesAnswer::totalCoins($from, $to, fn ($q) => $q->whereKey($u->id)), 'an agency purchase is not a purchase of the user with the same id');
    }
    // Guards with no test of their own in the module suites: a wrong checksum / signature must credit nothing.
    public function test_g1_codapay_wrong_checksum_from_an_allowed_ip_credits_nothing(): void
    {
        $this->requireFeatures('PaymentCodapay');
        config(['codapay.api_key' => 'coda-secret']);
        $u = $this->user(0);
        $o = $this->pending($u, 'codapay', 1000);

        $this->withServerVariables(['REMOTE_ADDR' => self::CODA_IP])
            ->getJson('/api/codapay-callback?' . http_build_query(['TxnId' => 'T-9', 'OrderId' => $o->id, 'TotalPrice' => '10', 'ResultCode' => '0', 'Checksum' => 'bad']))
            ->assertStatus(403);

        $this->assertSame(0, $this->balance($u));
        $this->assertSame(0, (int) DB::table('coin_logs')->where('id', $o->id)->value('status'));
    }

    public function test_g2_nowpayments_ipn_with_a_wrong_signature_changes_nothing(): void
    {
        $this->requireFeatures('PaymentNowPayments');
        config(['services.now_payments.ipn_secret' => 'ipn-secret']);
        $u = $this->user(0);
        DB::table('nowpayments_orders')->insert([
            'payment_id' => 'np-2', 'pay_currency' => 'btc', 'pay_amount' => 1, 'price_amount' => 10, 'price_currency' => 'usd',
            'payment_status' => 'waiting', 'order_id' => 'o-2', 'invoice_url' => 'https://x', 'user_id' => $u->id, 'pay_address' => '', 'amount_received' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->postJson('/api/now-payments-callback', ['payment_id' => 'np-2', 'payment_status' => 'paid'], ['x-nowpayments-sig' => str_repeat('a', 128)])->assertStatus(401);   // a wrong signature is refused whatever the gateway's state; nothing changes

        $this->assertSame('waiting', DB::table('nowpayments_orders')->where('payment_id', 'np-2')->value('payment_status'));
    }
    // Review of the fix (fady-gw-1030): the new gate, the package switch and the USD rule each need a test of their own.
    public function test_h1_routes_of_a_gateway_that_is_not_offered_answer_404_but_paypal_callback_stays_reachable(): void
    {
        $this->requireFeatures('PaymentPayPal');
        config(['services.now_payments.api_key' => '', 'services.now_payments.ipn_secret' => 'ipn-secret']);
        $this->assertSame(404, $this->get('/now-payment/1')->getStatusCode(), 'NowPayments page is closed while it is not offered');
        // a payment that was made must still settle: the IPN is behind its own signature, not behind the offer
        $this->assertSame(401, $this->postJson('/api/now-payments-callback', ['payment_id' => 'x'], ['x-nowpayments-sig' => 'a'])->getStatusCode());

        // an order already in flight at PayPal must still be able to settle: the callback is NOT behind the gate, it is behind PayPal's own verification
        Http::fake(['*' => Http::response(['verification_status' => 'FAILURE', 'access_token' => 't'], 200)]);
        $this->postJson('/api/paypal-callback', ['event_type' => 'PAYMENT.CAPTURE.COMPLETED'])->assertStatus(401);
    }

    public function test_h2_buy_coins_refuses_a_package_that_is_switched_off(): void
    {
        $this->app->make(GatewayRegistry::class)->register(new class extends GatewayDriver {
            public function type(): string { return 'zz_pack_off'; }
            public function addon(): string { return 'payment_gateways'; }
            public function begin(Request $request, Coin $coin, CoinLog $order, \Illuminate\Database\Eloquent\Model $payer): mixed
            {
                return \App\Helpers\Common::apiResponse(true, 'ok', 'https://pay.example/x', 200);
            }
        });
        $gw = PaymentCoin::create(['type' => 'zz_pack_off', 'package_type' => 'user', 'title' => 'p' . uniqid(), 'status' => 1]);
        // the package on first: a gateway with no package on sale is closed by the write of its last one (GatewayActivation::closeIfEmpty)
        $on = Coin::create(['usd' => 5, 'coin' => 500, 'status' => 1, 'payment_gateway_id' => $gw->id]);
        $off = Coin::create(['usd' => 5, 'coin' => 500, 'status' => 0, 'payment_gateway_id' => $gw->id]);
        $u = $this->user(0);
        Sanctum::actingAs($u);

        $this->postJson('/api/coins/buyCoins', ['coin_id' => $on->id])->assertStatus(200);          // the control: same gateway, package on
        $this->postJson('/api/coins/buyCoins', ['coin_id' => $off->id])->assertStatus(400);
        $this->assertSame(1, DB::table('coin_logs')->where('user_id', $u->id)->count(), 'only the order of the package that is on');
    }

    public function test_h3_stripe_takes_a_payment_only_in_usd(): void
    {
        foreach (['stripe_secret_key' => 'sk_live_adamtest', 'is_strip_active' => '1', 'stripe_webhook_secret' => 'whsec_x'] as $k => $v) {
            \App\Models\Setting::query()->updateOrCreate(['key' => $k], ['value' => $v]);
        }
        foreach (['usd' => true, ' USD ' => true, 'eur' => false, 'egp' => false] as $currency => $accepted) {
            \App\Models\Setting::query()->updateOrCreate(['key' => 'stripe_currency'], ['value' => $currency]);
            \Illuminate\Support\Facades\Cache::flush();

            $this->assertSame($accepted, \Modules\PaymentStripe\Services\StripeService::checkoutSettings() !== null, "currency '$currency'");
        }
    }
    // Throttle on the CashFree webhook, the save hook reading the saved values.
    public function test_k1_cashfree_webhook_is_rate_limited_per_ip_but_not_at_the_shared_api_limit(): void
    {
        $this->requireFeatures('PaymentCashFree');
        $route = collect(app('router')->getRoutes()->getRoutes())->first(fn ($r) => str_ends_with($r->uri(), 'cashfree/webhook'));
        $this->assertNotNull($route, 'CashFree module is installed');
        $this->assertContains('Illuminate\Routing\Middleware\ThrottleRequests:600,1', app('router')->gatherRouteMiddleware($route));
        $this->assertNotContains('Illuminate\Routing\Middleware\ThrottleRequests:api', app('router')->gatherRouteMiddleware($route));

        \Illuminate\Support\Facades\RateLimiter::clear('x');
        $last = 0;
        for ($i = 0; $i < 603; $i++) {
            $last = $this->postJson('/api/cashfree/webhook', ['x' => 1])->getStatusCode();
            if ($last === 429) {
                break;
            }
        }
        $this->assertSame(429, $last, 'a forged flood is stopped by the per-IP ceiling');
        $this->assertLessThanOrEqual(601, $i + 1, 'and not before the legitimate burst room is used');
        $this->assertGreaterThanOrEqual(600, $i, 'a real delivery burst of 600/min is let through');
    }

    public function test_k2_the_save_hook_switches_the_gateway_row_by_the_saved_values(): void
    {
        $gw = PaymentCoin::firstOrCreate(['type' => 'strip', 'package_type' => 'user'], ['title' => 'strip', 'status' => 1]);
        // a gateway opens only complete (GatewayActivation): its two keys saved and a package on sale; the switch under test is the only thing missing
        foreach (['stripe_secret_key' => 'sk_live_FIXTURE0008', 'stripe_webhook_secret' => 'whsec_FIXTURE0009'] as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        }
        \Illuminate\Support\Facades\Cache::flush();
        Coin::create(['usd' => 5, 'coin' => 500, 'status' => 1, 'payment_gateway_id' => $gw->id]);
        $gw->update(['status' => 1]);

        \App\Support\SettingsGuard::runOnSave(['payment_getaway_id' => (string) $gw->id, 'is_strip_active' => '0']);
        $this->assertSame(0, (int) $gw->fresh()->status, 'the saved page said off');

        \App\Support\SettingsGuard::runOnSave(['payment_getaway_id' => (string) $gw->id, 'is_strip_active' => '1']);
        $this->assertSame(1, (int) $gw->fresh()->status, 'and on again');
    }

    public function test_k3_the_save_hook_ignores_an_array_gateway_id_and_survives_an_array_value(): void
    {
        $gw = PaymentCoin::firstOrCreate(['type' => 'strip', 'package_type' => 'user'], ['title' => 'strip', 'status' => 1]);
        $gw->update(['status' => 1]);

        \App\Support\SettingsGuard::runOnSave(['payment_getaway_id' => [(string) $gw->id], 'is_strip_active' => '0']);
        $this->assertSame(1, (int) $gw->fresh()->status, 'an array id changes nothing');

        \App\Support\SettingsGuard::runOnSave(['payment_getaway_id' => (string) $gw->id, 'is_strip_active' => ['0']]);
        $this->assertSame(1, (int) $gw->fresh()->status, 'an array value is not a switch');
    }
}
