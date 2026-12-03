<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature\Payment;

use Modules\Wallet\Entities\CoinLog;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * #P3: the PayPal return page captures the order it names. Anyone who knew (or counted up to) a coin_log id could trigger the
 * capture; the link is now signed when the order is created, and only that link works.
 */
final class PayPalReturnRequiresSignedLinkTest extends TestCase
{
    use \Modules\Wallet\Tests\Support\NeedsOtherFeatures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->needs([], [], [], ['paypal.success']);
    }

    use DatabaseTransactions;

    private function paypalLog(): CoinLog
    {
        $user = User::factory()->create(['uid' => (string) random_int(10000000, 99999999)]);

        return CoinLog::query()->create([
            'user_id' => $user->id, 'paid_usd' => 5, 'obtained_coins' => 500, 'method' => 'paypal', 'trx' => 'PP-' . uniqid(), 'status' => 0,
        ]);
    }

    private function fakeApprovedOrder(): void
    {
        Http::fake([
            '*oauth2/token' => Http::response(['access_token' => 't']),
            '*checkout/orders/*/capture' => Http::response(['purchase_units' => [['payments' => ['captures' => [['status' => 'COMPLETED']]]]]]),
            '*checkout/orders/*' => Http::response(['status' => 'APPROVED']),
        ]);
    }

    private function captureCalls(): int
    {
        return Http::recorded(fn ($request) => str_contains($request->url(), '/capture'))->count();
    }

    public function test_a_bare_link_to_somebody_elses_order_captures_nothing(): void
    {
        $this->fakeApprovedOrder();
        $log = $this->paypalLog();

        $this->get('/api/paypal-return/' . $log->id)->assertStatus(403);

        Http::assertNothingSent();
    }

    public function test_the_signed_link_with_paypals_own_query_appended_still_works(): void
    {
        $this->fakeApprovedOrder();
        $log = $this->paypalLog();

        $url = URL::temporarySignedRoute('paypal.success', now()->addMinutes(60), ['orderId' => $log->id]) . '&token=PAYPALTOKEN&PayerID=PAYER1';
        $this->get($url)->assertOk();

        $this->assertSame(1, $this->captureCalls(), 'the buyer the link was made for must be able to capture');
    }

    public function test_a_signature_made_for_one_order_does_not_open_another(): void
    {
        $this->fakeApprovedOrder();
        $mine = $this->paypalLog();
        $theirs = $this->paypalLog();

        $signedForMine = URL::temporarySignedRoute('paypal.success', now()->addMinutes(60), ['orderId' => $mine->id]);
        $forged = str_replace('/paypal-return/' . $mine->id, '/paypal-return/' . $theirs->id, $signedForMine);

        $this->get($forged)->assertStatus(403);
        $this->assertSame(0, $this->captureCalls());
    }

    public function test_the_order_created_for_paypal_carries_a_signed_return_link(): void
    {
        Http::fake([
            '*oauth2/token' => Http::response(['access_token' => 't']),
            '*checkout/orders' => Http::response(['id' => 'ORD', 'status' => 'CREATED', 'links' => [['rel' => 'approve', 'href' => 'https://paypal.test/a']]]),
        ]);
        config(['paypal.base_url' => 'https://api-m.sandbox.paypal.com', 'paypal.client_id' => 'cid', 'paypal.client_secret' => 'csecret', 'paypal.webhook_id' => 'wh-1', 'paypal.currency' => 'USD']);   // offered: its pages answer
        $log = $this->paypalLog();
        CoinLog::query()->whereKey($log->id)->update(['trx' => null]);
        Sanctum::actingAs(User::query()->findOrFail($log->user_id));

        $this->postJson('/paypal/create-order', ['referenceId' => $log->id])->assertOk();

        $sent = Http::recorded(fn ($request) => str_ends_with($request->url(), '/orders'))->first()[0];
        $returnUrl = json_decode($sent->body(), true)['application_context']['return_url'];

        $this->assertStringContainsString('signature=', $returnUrl);
        $this->assertTrue(Request::create($returnUrl)->hasValidSignature(), 'the return link PayPal is given is not validly signed');
    }

    public function test_an_expired_link_captures_nothing(): void
    {
        $this->fakeApprovedOrder();
        $log = $this->paypalLog();

        $expired = URL::temporarySignedRoute('paypal.success', now()->subMinute(), ['orderId' => $log->id]);

        $this->get($expired . '&token=PAYPALTOKEN&PayerID=PAYER1')->assertStatus(403);
        $this->assertSame(0, $this->captureCalls());
    }

    public function test_the_return_link_expires_in_an_hour(): void
    {
        Http::fake([
            '*oauth2/token' => Http::response(['access_token' => 't']),
            '*checkout/orders' => Http::response(['id' => 'ORD', 'status' => 'CREATED', 'links' => [['rel' => 'approve', 'href' => 'https://paypal.test/a']]]),
        ]);
        config(['paypal.base_url' => 'https://api-m.sandbox.paypal.com', 'paypal.client_id' => 'cid', 'paypal.client_secret' => 'csecret', 'paypal.webhook_id' => 'wh-1', 'paypal.currency' => 'USD']);   // offered: its pages answer
        $log = $this->paypalLog();
        CoinLog::query()->whereKey($log->id)->update(['trx' => null]);
        Sanctum::actingAs(User::query()->findOrFail($log->user_id));

        $this->postJson('/paypal/create-order', ['referenceId' => $log->id])->assertOk();

        $sent = Http::recorded(fn ($request) => str_ends_with($request->url(), '/orders'))->first()[0];
        $returnUrl = json_decode($sent->body(), true)['application_context']['return_url'];
        parse_str((string) parse_url($returnUrl, PHP_URL_QUERY), $query);

        $this->assertArrayHasKey('expires', $query, 'the return link never expires');
        $this->assertEqualsWithDelta(now()->addMinutes(60)->timestamp, (int) $query['expires'], 120);
    }
}
