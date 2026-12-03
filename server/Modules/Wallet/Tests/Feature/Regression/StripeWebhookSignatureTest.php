<?php

namespace Modules\Wallet\Tests\Feature\Regression;

use Modules\Wallet\Tests\Support\NeedsOtherFeatures;
use Tests\Feature\Regression\RegressionTestCase;

use Modules\Wallet\Entities\CoinLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * POST /api/stripe-callback is public and mints coins.
 *
 * Stripe verifies a callback with hash_hmac('sha256', "{$ts}.{$payload}",
 * $secret) (vendor/stripe/stripe-php/lib/WebhookSignature.php:136). hash_hmac
 * accepts an EMPTY key and still returns a deterministic digest, so while
 * `stripe_webhook_secret` was unset — its state on the demo and on all three
 * client installs — anyone could compute the header themselves, hand the
 * endpoint a checkout.session.completed for any pending coin_log id, and get it
 * credited. Webhook::constructEvent() never complains about a blank secret; the
 * controller had to.
 *
 * Second hole in the same handler: the claim ran unscoped
 * (`webhookPayment($orderId, newTrx: $trxId)` with no method), and order_id is
 * just a coin_log primary key. A Stripe callback could therefore settle a
 * pending Fawry / Codapay / Huawei / Google order — a gateway Stripe has no
 * business speaking for, and one that stays reachable even when Stripe is
 * switched off entirely.
 *
 * Guards below, in order:
 *   1. blank secret (missing row, then empty string) => refuse, credit nothing
 *   2. missing signature header               => refuse, credit nothing
 *   3. wrong secret                           => refuse, credit nothing
 *   4. correct secret, both Stripe methods    => credits, unchanged
 *   5. correct secret, foreign gateway's order => refuses to settle it
 */
class StripeWebhookSignatureTest extends RegressionTestCase
{
    use NeedsOtherFeatures;

    private const WEBHOOK_SECRET = 'whsec_regression_fixture_secret';

    protected function setUp(): void
    {
        parent::setUp();
        $this->needs(['coin_logs'], ['api/stripe-callback']);

        $this->setSetting('stripe_test_secret_key', 'sk_test_regression_fixture');
    }

    private function setSetting(string $key, ?string $value): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => $key],
            ['value' => $value, 'created_at' => now(), 'updated_at' => now()]
        );
    }

    private function forgetSetting(string $key): void
    {
        DB::table('settings')->where('key', $key)->delete();
    }

    private function makePendingCoinLog(User $user, string $method, int $coins = 4000): CoinLog
    {
        return CoinLog::create([
            'obtained_coins' => $coins,
            'paid_usd'       => 10,
            'user_id'        => $user->id,
            'user_type'      => User::class,
            'method'         => $method,
            'status'         => 0,
            'trx'            => 'regression-' . Str::random(16),
        ]);
    }

    private function eventPayload(int $orderId, string $paymentIntent): string
    {
        return json_encode([
            'id'   => 'evt_regression_' . Str::random(10),
            'type' => 'checkout.session.completed',
            'data' => [
                'object' => [
                    'id'             => 'cs_test_' . Str::random(10),
                    'object'         => 'checkout.session',
                    'metadata'       => ['order_id' => (string) $orderId],
                    'payment_intent' => $paymentIntent,
                    'payment_status' => 'paid',
                    'amount_total'   => 1000,
                    'currency'       => 'usd',
                ],
            ],
        ]);
    }

    /**
     * Exactly what an attacker can build: Stripe's own signing scheme applied
     * to whatever secret they believe is in force ('' when none is configured).
     */
    private function signature(string $payload, string $secret): string
    {
        $timestamp = time();

        return 't=' . $timestamp . ',v1=' . hash_hmac('sha256', "{$timestamp}.{$payload}", $secret);
    }

    private function postCallback(string $payload, ?string $signature)
    {
        $headers = ['CONTENT_TYPE' => 'application/json'];

        if ($signature !== null) {
            $headers['HTTP_STRIPE_SIGNATURE'] = $signature;
        }

        return $this->call('POST', '/api/stripe-callback', [], [], [], $headers, $payload);
    }

    public function test_forged_callback_is_refused_while_the_webhook_secret_row_is_missing(): void
    {
        $this->forgetSetting('stripe_webhook_secret');

        $user    = $this->makeUser(['coin_balance' => 0]);
        $coinLog = $this->makePendingCoinLog($user, 'strip');

        $payload = $this->eventPayload($coinLog->id, 'pi_forged_' . Str::random(8));

        // Signed with '' — the value the empty setting actually feeds into
        // hash_hmac. Before the fix this digest matched and the coins were
        // minted for free.
        $response = $this->postCallback($payload, $this->signature($payload, ''));

        $this->assertSame(0, (int) $user->fresh()->coin_balance, 'An unverifiable callback must not mint coins.');
        $this->assertSame(0, (int) $coinLog->fresh()->status, 'The pending order must stay unsettled.');
        $response->assertStatus(500);
    }

    public function test_forged_callback_is_refused_while_the_webhook_secret_is_an_empty_string(): void
    {
        $this->setSetting('stripe_webhook_secret', '');

        $user    = $this->makeUser(['coin_balance' => 0]);
        $coinLog = $this->makePendingCoinLog($user, 'card');

        $payload  = $this->eventPayload($coinLog->id, 'pi_forged_' . Str::random(8));
        $response = $this->postCallback($payload, $this->signature($payload, ''));

        $this->assertSame(0, (int) $user->fresh()->coin_balance);
        $this->assertSame(0, (int) $coinLog->fresh()->status);
        $response->assertStatus(500);
    }

    public function test_callback_without_a_signature_header_is_refused(): void
    {
        $this->setSetting('stripe_webhook_secret', self::WEBHOOK_SECRET);

        $user    = $this->makeUser(['coin_balance' => 0]);
        $coinLog = $this->makePendingCoinLog($user, 'strip');

        $response = $this->postCallback($this->eventPayload($coinLog->id, 'pi_' . Str::random(8)), null);

        $response->assertStatus(400);

        $this->assertSame(0, (int) $user->fresh()->coin_balance);
        $this->assertSame(0, (int) $coinLog->fresh()->status);
    }

    public function test_callback_signed_with_the_wrong_secret_is_refused(): void
    {
        $this->setSetting('stripe_webhook_secret', self::WEBHOOK_SECRET);

        $user    = $this->makeUser(['coin_balance' => 0]);
        $coinLog = $this->makePendingCoinLog($user, 'strip');

        $payload  = $this->eventPayload($coinLog->id, 'pi_' . Str::random(8));
        $response = $this->postCallback($payload, $this->signature($payload, 'whsec_not_the_real_one'));

        $response->assertStatus(400);

        $this->assertSame(0, (int) $user->fresh()->coin_balance);
        $this->assertSame(0, (int) $coinLog->fresh()->status);
    }

    /**
     * The two Stripe entry points file their coin_log under different methods:
     * 'card' (StripeController::pay) and 'strip' (Domain\Services\CoinService).
     * Scoping the claim must not cost either of them a settlement.
     *
     * @dataProvider stripeMethods
     */
    public function test_properly_signed_callback_still_credits_both_stripe_methods(string $method): void
    {
        $this->setSetting('stripe_webhook_secret', self::WEBHOOK_SECRET);

        $user    = $this->makeUser(['coin_balance' => 0]);
        $coinLog = $this->makePendingCoinLog($user, $method, 4000);

        $intent   = 'pi_' . Str::random(12);
        $payload  = $this->eventPayload($coinLog->id, $intent);
        $response = $this->postCallback($payload, $this->signature($payload, self::WEBHOOK_SECRET));

        $response->assertOk();
        $response->assertJsonPath('status', true);

        $this->assertSame(4000, (int) $user->fresh()->coin_balance, "A genuine '{$method}' checkout must still be credited.");

        $settled = $coinLog->fresh();
        $this->assertSame(1, (int) $settled->status);
        $this->assertSame($intent, $settled->trx, 'The gateway reference must be stamped onto the settled order.');
    }

    public static function stripeMethods(): array
    {
        return [
            'checkout via StripeController::pay' => ['card'],
            'checkout via CoinService'           => ['strip'],
        ];
    }

    /**
     * order_id is a plain coin_log primary key. Unscoped, a valid Stripe
     * callback settled any gateway's pending order — including gateways the
     * caller never paid.
     *
     * @dataProvider foreignGateways
     */
    public function test_stripe_callback_cannot_settle_another_gateways_pending_order(string $method): void
    {
        $this->setSetting('stripe_webhook_secret', self::WEBHOOK_SECRET);

        $user    = $this->makeUser(['coin_balance' => 0]);
        $coinLog = $this->makePendingCoinLog($user, $method, 9000);

        $payload  = $this->eventPayload($coinLog->id, 'pi_' . Str::random(12));
        $response = $this->postCallback($payload, $this->signature($payload, self::WEBHOOK_SECRET));

        $this->assertSame(0, (int) $user->fresh()->coin_balance, "A Stripe callback must not credit a '{$method}' order.");
        $this->assertSame(0, (int) $coinLog->fresh()->status, "The '{$method}' order must stay pending for its own gateway.");

        $response->assertOk();
        $response->assertJsonPath('reason', 'Transaction not found');
    }

    public static function foreignGateways(): array
    {
        return [
            'fawry'      => ['fawry'],
            'codapay'    => ['codapay'],
            'huawei_pay' => ['huawei_pay'],
            'google_pay' => ['google_pay'],
        ];
    }

    /**
     * Replay of a genuine, correctly signed callback still credits exactly
     * once — the locked claim in PaymentTrait is untouched by this change.
     */
    public function test_replayed_valid_callback_credits_once(): void
    {
        $this->setSetting('stripe_webhook_secret', self::WEBHOOK_SECRET);

        $user    = $this->makeUser(['coin_balance' => 0]);
        $coinLog = $this->makePendingCoinLog($user, 'strip', 4000);

        $payload = $this->eventPayload($coinLog->id, 'pi_' . Str::random(12));

        $this->postCallback($payload, $this->signature($payload, self::WEBHOOK_SECRET))->assertOk();
        $second = $this->postCallback($payload, $this->signature($payload, self::WEBHOOK_SECRET));

        $second->assertJsonPath('reason', 'Transaction already processed');
        $this->assertSame(4000, (int) $user->fresh()->coin_balance, 'A replay must not double-credit.');
    }
}
