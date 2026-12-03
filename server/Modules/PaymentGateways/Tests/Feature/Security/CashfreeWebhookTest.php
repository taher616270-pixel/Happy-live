<?php

namespace Modules\PaymentGateways\Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateways\Entities\UserCoinPayment;
use Tests\TestCase;

/**
 * The Cashfree webhook credits coins to a user. Three things were wrong, all of them money:
 *
 * 1. Its route carries the middleware alias `cashfree.verify` and no class was ever registered under it: every delivery died with
 *    "Target class [cashfree.verify] does not exist" before the controller ran. The alias now points at VerifyCashfreeWebhook, which
 *    fails CLOSED (the controller trusts the caller-supplied payment_status, so an unsigned or wrongly signed call must never reach it).
 * 2. The controller caught every exception, logged it and answered 200. To a provider 2xx is "delivered, never retry", so a lock wait
 *    timeout while crediting left the customer paid and uncredited for good. It answers 500 now, so Cashfree redelivers.
 * 3. A redelivery must not double the credit: the credit and the status change are ONE transaction, the payment row is locked and its
 *    status re-read under the lock. A failed delivery rolls back (the payment stays `initial`); a delivered one is skipped.
 *
 * @group security
 */
class CashfreeWebhookTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\PaymentGateways\Tests\Support\RequiresFeatures;

    /** @var list<string> the webhook is the add-on's: judged where the add-on is installed and on */
    protected array $needsFeatures = ['PaymentCashFree'];

    private const SECRET = 'cashfree-test-secret';
    private const COINS = 500;

    // the order's quote (the amount and the currency the buyer was asked to pay): a delivery that does not say the same is not delivered (CreditsPaidOrders::orderPaidMatches)
    private const PAID = 175.0;
    private const CURRENCY = 'INR';

    private User $user;
    private int $coinId;
    private string $reference;

    protected function setUp(): void
    {
        parent::setUp();

        config(['payment.cashfree.secret_key' => self::SECRET]);

        $this->user = User::factory()->create(['coin_balance' => 100]);
        $this->coinId = (int) DB::table('coins')->insertGetId([
            'usd' => 5, 'coin' => self::COINS, 'status' => 1, 'payment_gateway_id' => \Modules\PaymentGateways\Entities\PaymentCoin::updateOrCreate(['type' => 'cash_free', 'package_type' => 'user'], ['title' => 'cashfree', 'status' => 1])->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->reference = 'order_' . random_int(1000000000, 9999999999);
        UserCoinPayment::query()->create(['reference_id' => $this->reference, 'user_id' => $this->user->id, 'coin_id' => $this->coinId, 'expected_amount' => self::PAID, 'expected_currency' => self::CURRENCY]);
    }

    private function payload(string $status = 'SUCCESS', ?string $reference = null): string
    {
        return json_encode(['data' => [
            'order' => ['order_id' => $reference ?? $this->reference, 'order_amount' => 100],
            'payment' => ['cf_payment_id' => 'cf_' . random_int(100000, 999999), 'payment_status' => $status, 'payment_amount' => self::PAID, 'payment_currency' => self::CURRENCY],
        ]]);
    }

    private function deliver(string $raw, ?string $signature = null, ?string $timestamp = '1760000000'): \Illuminate\Testing\TestResponse
    {
        $server = ['CONTENT_TYPE' => 'application/json'];
        if ($timestamp !== null) {
            $server['HTTP_X_WEBHOOK_TIMESTAMP'] = $timestamp;
            $signature ??= base64_encode(hash_hmac('sha256', $timestamp . $raw, self::SECRET, true));
        }
        if ($signature !== null) {
            $server['HTTP_X_WEBHOOK_SIGNATURE'] = $signature;
        }

        return $this->call('POST', 'api/cashfree/webhook', [], [], [], $server, $raw);
    }

    private function balance(): int
    {
        return (int) DB::table('users')->where('id', $this->user->id)->value('coin_balance');
    }

    private function paymentStatus(): string
    {
        return (string) DB::table('user_coin_payments')->where('reference_id', $this->reference)->value('status');
    }

    // ---- the signature (the alias that had no class) ---------------------------------------------------------------------------------

    public function test_the_route_alias_has_a_class_behind_it(): void
    {
        $this->assertArrayHasKey('cashfree.verify', app('router')->getMiddleware());
    }

    public function test_an_unsigned_delivery_is_refused_and_credits_nothing(): void
    {
        $this->deliver($this->payload(), null, null)->assertStatus(401);

        $this->assertSame(100, $this->balance());
        $this->assertSame('initial', $this->paymentStatus());
    }

    public function test_a_wrongly_signed_delivery_is_refused_and_credits_nothing(): void
    {
        $this->deliver($this->payload(), 'bm90LXRoZS1zaWduYXR1cmU=')->assertStatus(401);

        $this->assertSame(100, $this->balance());
        $this->assertSame('initial', $this->paymentStatus());
    }

    public function test_a_signature_over_a_different_body_is_refused(): void
    {
        $signedBody = $this->payload('PENDING');
        $signature = base64_encode(hash_hmac('sha256', '1760000000' . $signedBody, self::SECRET, true));

        // the attacker keeps the signature of a harmless delivery and swaps the body for a SUCCESS
        $this->deliver($this->payload('SUCCESS'), $signature)->assertStatus(401);

        $this->assertSame(100, $this->balance());
    }

    public function test_with_no_secret_configured_nothing_is_accepted(): void
    {
        config(['payment.cashfree.secret_key' => '']);

        $this->deliver($this->payload())->assertStatus(500);

        $this->assertSame(100, $this->balance());
    }

    // ---- crediting ---------------------------------------------------------------------------------------------------------------

    public function test_a_signed_success_credits_once_and_a_redelivery_does_not_credit_again(): void
    {
        $raw = $this->payload();

        $this->deliver($raw)->assertOk();
        $this->assertSame(100 + self::COINS, $this->balance());
        $this->assertSame('success', $this->paymentStatus());

        $this->deliver($raw)->assertOk();
        $this->deliver($this->payload())->assertOk();   // a fresh delivery for the same order (a new cf_payment_id)

        $this->assertSame(100 + self::COINS, $this->balance(), 'the replays credited again');
    }

    public function test_a_failure_during_the_credit_answers_non_200_and_the_retry_credits_once(): void
    {
        $fail = true;
        UserCoinPayment::saving(function () use (&$fail) {
            if ($fail) {
                // not worded like a lock timeout on purpose: inside the test's own outer transaction the framework treats a concurrency error
                // as "let the outermost transaction retry" and skips the savepoint rollback, which production (no outer transaction) never does
                throw new \RuntimeException('simulated failure while saving the payment');
            }
        });

        $first = $this->deliver($this->payload());

        $this->assertSame(500, $first->getStatusCode(), 'a failed delivery must not be acknowledged as delivered');
        $this->assertStringNotContainsString('simulated failure', $first->getContent(), 'the exception text must not reach the provider');
        $this->assertSame('initial', $this->paymentStatus(), 'the failed delivery rolled back: the payment is still initial');
        $this->assertSame(100, $this->balance(), 'and nothing was credited');

        $fail = false;                                   // the provider redelivers, this time it works
        $this->deliver($this->payload())->assertOk();
        $this->assertSame('success', $this->paymentStatus());
        $this->assertSame(100 + self::COINS, $this->balance(), 'the retry credited once');

        $this->deliver($this->payload())->assertOk();    // and once more after success
        $this->assertSame(100 + self::COINS, $this->balance(), 'a second redelivery after success credited again');
    }

    public function test_a_delivery_that_loses_the_race_to_a_concurrent_one_does_not_credit_twice(): void
    {
        // The controller reads the payment (still `initial`), and only then locks it. Between the two reads a concurrent delivery of the same
        // order commits: simulated from the model's `retrieved` event, right after the controller's first read hydrated the old state.
        $reads = 0;
        UserCoinPayment::retrieved(function ($payment) use (&$reads) {
            if ($payment->reference_id !== $this->reference || ++$reads !== 1) {
                return;
            }
            DB::table('users')->where('id', $this->user->id)->increment('coin_balance', self::COINS);
            DB::table('user_coin_payments')->where('id', $payment->id)->update(['status' => 'success']);
        });

        $this->deliver($this->payload())->assertOk();

        $this->assertSame(100 + self::COINS, $this->balance(), 'the losing delivery credited again: the status is not re-read under the lock');
    }

    // ---- the signature is over the RAW bytes -----------------------------------------------------------------------------------------

    public function test_a_pretty_printed_body_with_non_ascii_and_escaped_slashes_is_accepted_when_signed_over_its_raw_bytes(): void
    {
        // What a provider really sends is not json_encode()'s compact default: line breaks, indentation, a raw é (UTF-8 bytes, not é) and an
        // escaped slash (\/). A verifier that re-serialises the parsed body ($request->all() -> json_encode) rebuilds different bytes and would refuse
        // every such delivery (or, worse, be "fixed" by loosening the check). The signature must be computed over getContent().
        $raw = json_encode([
            'type' => 'PAYMENT_SUCCESS_WEBHOOK',
            'data' => [
                'order' => ['order_id' => $this->reference, 'order_amount' => 100.5, 'order_tags' => ['note' => 'caf' . "\xc3\xa9" . ' / dossier']],
                'payment' => ['cf_payment_id' => 'cf_7001', 'payment_status' => 'SUCCESS', 'payment_amount' => self::PAID, 'payment_currency' => self::CURRENCY, 'payment_message' => "line one\nline two"],
                'customer_details' => ['customer_name' => 'Jos' . "\xc3\xa9" . ' Mu' . "\xc3\xb1" . 'oz'],
            ],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        $this->assertStringContainsString("\n", $raw);
        $this->assertStringContainsString('\/', $raw, 'the fixture must carry an escaped slash');
        $this->assertStringContainsString("\xc3\xa9", $raw, 'and a raw non-ascii character');
        $this->assertNotSame($raw, json_encode(json_decode($raw, true)), 'and must differ from what a re-serialisation would rebuild');

        $this->deliver($raw)->assertOk();

        $this->assertSame('success', $this->paymentStatus(), 'a correctly signed delivery was refused: the signature is not over the raw body');
        $this->assertSame(100 + self::COINS, $this->balance());
    }

    // ---- no 429 on consecutive deliveries ----------------------------------------------------------------------------------------------

    public function test_the_webhook_route_has_its_own_high_limit_and_not_the_api_one(): void
    {
        $route = null;
        foreach (app('router')->getRoutes() as $candidate) {
            if ($candidate->uri() === 'api/cashfree/webhook') {
                $route = $candidate;
            }
        }
        $this->assertNotNull($route);

        // the `api` group is only a name until it is resolved: resolve it the way the router does, minus what the route excludes
        $middleware = app('router')->resolveMiddleware($route->gatherMiddleware(), $route->excludedMiddleware());

        $this->assertNotEmpty(array_filter($middleware, fn ($m) => is_string($m) && str_contains($m, 'Sanctum') || $m === \Illuminate\Routing\Middleware\SubstituteBindings::class), 'the group was resolved');
        $throttles = array_values(array_filter($middleware, fn ($m) => is_string($m) && (str_starts_with($m, 'throttle') || str_contains($m, 'ThrottleRequests'))));
        $this->assertSame(['Illuminate\Routing\Middleware\ThrottleRequests:600,1'], $throttles, 'exactly one limiter, 600 a minute: not the api one (90), not none');
        $this->assertContains('cashfree.verify', $route->gatherMiddleware(), 'and it still authenticates itself');
    }

    public function test_a_forged_flood_is_stopped_at_the_ceiling_not_logged_forever(): void
    {
        // Unauthenticated, wrongly signed: each one writes a warning line. With no limiter at all this runs for as long as the caller likes.
        \Illuminate\Support\Facades\Log::spy();

        $codes = [];
        for ($i = 0; $i < 605; $i++) {
            $codes[] = $this->deliver($this->payload(), 'Zm9yZ2Vk')->getStatusCode();
        }

        $counts = array_count_values($codes);
        $this->assertSame(600, $counts[401] ?? 0, 'the first 600 are answered (refused) by the signature check');
        $this->assertSame(5, $counts[429] ?? 0, 'and the rest are throttled before they reach it');
        $this->assertSame(100, $this->balance(), 'nothing was credited by any of them');
    }

    public function test_a_burst_of_signed_deliveries_is_never_answered_429(): void
    {
        // throttle:api is 90 a minute per IP; a provider that redelivers after a maintenance window sends more than that from one address
        $codes = [];
        for ($i = 0; $i < 100; $i++) {
            $codes[] = $this->deliver($this->payload('PENDING'))->getStatusCode();
        }

        $this->assertNotContains(429, $codes, 'a delivery was throttled: the provider counts a 429 as a failed delivery');
        $this->assertSame([200], array_values(array_unique($codes)));
    }

    public function test_a_failed_payment_status_and_an_unknown_order_credit_nothing_and_are_acknowledged(): void
    {
        $this->deliver($this->payload('FAILED'))->assertOk();
        $this->deliver($this->payload('SUCCESS', 'order_does_not_exist'))->assertOk();

        $this->assertSame(100, $this->balance());
        $this->assertSame('initial', $this->paymentStatus());
    }
}
