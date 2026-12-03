<?php

namespace Modules\PaymentGateways\Tests\Feature;

use Illuminate\Contracts\Foundation\MaintenanceMode;
use Tests\TestCase;

/**
 * The payment callbacks stay reachable while the deploy has the site in maintenance mode; the user-facing pages of the same providers stay behind the 503 (the list is a money decision).
 *
 * @group deploy
 */
class MaintenanceExceptListTest extends TestCase
{
    use \Modules\PaymentGateways\Tests\Support\RequiresFeatures;

    private const EXEMPT = [
        'api/stripe-callback',
        'api/now-payments-callback',
        'api/payment-callback',
    ];

    private const BLOCKED = [
        'api/paypal-return/1',
        'api/codapay-success/1/EG',
        'api/cashfree/checkout',
        'api/cashfree/status',
    ];

    private function fakeMaintenance(): void
    {
        $this->app->instance(MaintenanceMode::class, new class implements MaintenanceMode {
            public function activate(array $payload): void {}
            public function deactivate(): void {}
            public function active(): bool { return true; }
            public function data(): array { return ['retry' => 60, 'status' => 503, 'secret' => null]; }
        });
    }

    public function test_in_maintenance_the_neighbours_answer_503_and_an_exempt_webhook_reaches_its_own_checks(): void
    {
        $this->requireFeatures('PaymentNowPayments', 'PaymentOpay');
        $this->fakeMaintenance();

        foreach (self::BLOCKED as $uri) {
            $this->postJson($uri)->assertStatus(503);
        }

        foreach (self::EXEMPT as $uri) {
            // the maintenance page carries Retry-After (the fake driver says 60); a handler of its own may answer 503 too, which is not the maintenance page; an api answer of the maintenance page loses that header in the exception handler, so it is told by its code too
            $response = $this->postJson($uri);
            $this->assertFalse($response->headers->has('Retry-After') || ($response->getStatusCode() === 503 && $response->json('code') === 'common.unavailable'), "{$uri} was answered by the maintenance page; its provider would see a 503 (got {$response->getStatusCode()})");
        }
    }
}
