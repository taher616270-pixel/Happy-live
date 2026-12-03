<?php

namespace Modules\PaymentGateways\Tests\Feature\ApiContract;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Fawry is gone (owner decision 2026-09-16) and the removal must not take a
 * neighbouring gateway with it.
 *
 * The callback wrote to `payment_method_histories` / `game_charge_histories`,
 * both dropped from the schema in the 2026-09-14 cleanup, so every webhook hit
 * was a 500 - silently, because Fawry answers a webhook failure by retrying,
 * not by telling the buyer. Measured before removal: zero rows in either table
 * on every client, the tables absent entirely on demo, and the only
 * `coin_logs` traffic anywhere was 9 rows on demo, all `status = 0` (never
 * paid). Nothing was carrying money through this path.
 *
 * `/api/fawry-callback` and `/api/fawry/done` are therefore expected to 404.
 * The second half of this test is the part worth keeping: the PayPal and
 * Codapay callbacks sat on the adjacent lines of routes/api.php, and a removal
 * that takes an extra line out of that block reads exactly like a clean one
 * until a live payment stops settling.
 */
class RetiredGatewayRoutesGoneTest extends TestCase
{
    use \Modules\PaymentGateways\Tests\Support\RequiresFeatures;

    /** Gateways that were never in scope and must survive the Fawry removal. */
    private const SURVIVING_GATEWAY_ROUTES = [
        'api/paypal-callback',
        'api/paypal-return/{orderId}',
        'api/paypal-cancel/{orderId}',
        'api/codapay-callback',
        'api/codapay-success/{id}/{country}/{token}',
        'api/cashfree/webhook',
    ];

    private function registeredUris(): array
    {
        return collect(Route::getRoutes())->map->uri()->all();
    }

    public function test_the_fawry_routes_are_no_longer_registered(): void
    {
        $fawry = array_values(array_filter(
            $this->registeredUris(),
            fn (string $uri): bool => str_contains($uri, 'fawry')
        ));

        $this->assertSame([], $fawry, 'A Fawry route is back: ' . implode(', ', $fawry));
    }

    public function test_the_fawry_callback_answers_404(): void
    {
        $this->postJson('/api/fawry-callback', [
            'fawryRefNumber'    => '123456',
            'merchantRefNumber' => 'utd-test-ref',
            'orderStatus'       => 'PAID',
        ])->assertNotFound();

        $this->getJson('/api/fawry/done?merchantRefNumber=utd-test-ref&statusCode=200')
            ->assertNotFound();
    }

    public function test_every_other_payment_gateway_is_still_routed(): void
    {
        $this->requireFeatures('PaymentPayPal', 'PaymentCodapay', 'PaymentCashFree');
        $live = $this->registeredUris();

        foreach (self::SURVIVING_GATEWAY_ROUTES as $uri) {
            $this->assertContains(
                $uri,
                $live,
                $uri . ' disappeared with the Fawry removal. It is a different gateway.'
            );
        }
    }

    public function test_the_classes_that_only_served_fawry_are_deleted(): void
    {
        foreach ([
            'App\Http\Controllers\Api\V1\PaymentMethodController',
            'App\Models\PaymentMethodHistory',
            'App\Models\GameChargeHistory',
            'App\Admin\Controllers\GameChargeHistoryController',
        ] as $fqcn) {
            $this->assertFalse(
                class_exists($fqcn),
                $fqcn . ' is back. Its only writes targeted tables that no longer exist.'
            );
        }
    }

    /**
     * app/Admin/routes.php:316 still declares
     * `Route::resource('game-charge-histories', GameChargeHistoryController::class)`.
     * `::class` on a deleted class is a plain string, so the route registers
     * and only explodes on the first click. That line, plus its import on
     * line 44, is the one piece of this removal not applied here - the file was
     * held by another change at the time. Assert it once the line is out.
     */
}
