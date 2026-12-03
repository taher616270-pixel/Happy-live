<?php

namespace Modules\PaymentGateways\Tests\Feature\Idempotency;

use Tests\Feature\Idempotency\PurchaseRoutesAreIdempotentTest;

use Modules\PaymentGateways\Http\Controllers\Api\V1\ChargeController;
use App\Http\Middleware\EnsureIdempotentRequest;
use Illuminate\Support\Facades\Route;
use Modules\PaymentGateways\Http\Controllers\Api\ChargeAgentLookupsController;
use Tests\TestCase;

/**
 * #1045: the six doors that move a user's or an agency's coins when an agent / agency owner
 * charges (the app's "charge" screens) carry the Idempotency-Key guard, and it is the LAST
 * middleware on each, so a ban / feature-flag / throttle refusal is never recorded as the
 * answer to a charge. Taking `->middleware('idempotent:charge.*')` off any one of them
 * fails exactly that route's case.
 *
 * The key is optional (config idempotency.enforce_key = false): this pins the wiring, not
 * a requirement on old app builds. Behaviour of the guard itself is
 * PurchaseRoutesAreIdempotentTest.
 */
class ChargeRoutesAreIdempotentTest extends TestCase
{
    public static function chargeDoors(): array
    {
        return [
            'send money to host'     => [ChargeController::class, 'sendMoneyFoeHost', 'charge.send_money'],
            'dollar for owner'       => [ChargeController::class, 'ChargeDollarForOwner', 'charge.dollar_for_owner'],
            'charge to'              => [ChargeController::class, 'chargeTo', 'charge.to'],
            'agency to another'      => [ChargeController::class, 'chargeFromAgencyToAnother', 'charge.agency_to_another'],
        ];
    }

    /** @dataProvider chargeDoors */
    public function test_the_charge_door_runs_the_idempotency_guard_last(string $controller, string $method, string $endpoint): void
    {
        $wanted = ltrim($controller, '\\') . '@' . $method;

        $routes = collect(Route::getRoutes()->getRoutes())->filter(
            fn ($r) => ltrim((string) ($r->getAction('controller') ?? ''), '\\') === $wanted
                && in_array('POST', $r->methods(), true)
        );

        $this->assertGreaterThan(0, $routes->count(), "no POST route is bound to {$wanted}");

        foreach ($routes as $route) {
            $middleware = app('router')->gatherRouteMiddleware($route);

            $this->assertSame(
                EnsureIdempotentRequest::class . ':' . $endpoint,
                end($middleware),
                "/{$route->uri()} must end with the idempotency guard for '{$endpoint}'"
            );
        }
    }
}
