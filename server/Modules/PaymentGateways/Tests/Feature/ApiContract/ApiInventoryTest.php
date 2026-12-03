<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\ApiContract;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The inventory of the APIs the app calls on this feature (the gateways' provider callbacks are answered by their own tests): the list is
 * pinned, so a route added or removed fails here until it is listed, and every one of them answers a signed-in user with a JSON body and
 * never a server error, with the empty request the app sends before the user has filled anything.
 */
final class ApiInventoryTest extends TestCase
{
    use DatabaseTransactions;

    private const APP_CALLS = [
        'DELETE api/agencies/payment-methods/{id}',
        'GET api/agencies/activity',
        'GET api/agencies/charge-agent-history',
        'GET api/agencies/charge-rates',
        'GET api/agencies/charge_co_for_usersHistory',
        'GET api/agencies/charge_dollar_for_OwnerHistory',
        'GET api/agencies/get-info/{agency?}',
        'GET api/agencies/payment-methods',
        'GET api/agencies/resolve',
        'GET api/agencies/stats',
        'GET api/agencies/topup/methods',
        'GET api/agencies/topup/methods/{id}/products',
        'GET api/agencies/topup/requests',
        'GET api/agencies/withdraw/methods',
        'GET api/agencies/withdraw/overview',
        'GET api/agencies/withdraw/requests',
        'GET api/charge-country',
        'GET api/coins/list',
        'GET api/coins/payment',
        'GET api/payment-gateway',
        'GET api/search/charges',
        'POST api/agencies/charge-agency',
        'POST api/agencies/charge_co_for_users',
        'POST api/agencies/charge_dollar_for_owner',
        'POST api/agencies/charge_to',
        'POST api/agencies/payment-methods',
        'POST api/agencies/payment-methods/reorder',
        'POST api/agencies/payment-methods/{id}',
        'POST api/agencies/search-agent',
        'POST api/agencies/topup/requests',
        'POST api/agencies/update-info',
        'POST api/agencies/withdraw/quote',
        'POST api/agencies/withdraw/requests',
        'POST api/charge_history',
        'POST api/coins/buyCoins',
        'POST api/search-user-agency',
        'POST api/user-charge-coins',
    ];

    private const SIGNED_BY_THE_PROVIDER = ['api/cashfree/', 'api/codapay-', 'api/payment-callback', 'api/payment/', 'api/stripe-', 'api/google-pay-purchased', 'api/stripe-pay'];

    private function appRoutes(): array
    {
        $calls = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $action = $route->getActionName();
            $own = str_contains($action, 'Modules\\PaymentGateways\\Http\\Controllers\\Api\\')
                || str_contains($action, 'Modules\\PaymentGateways\\Http\\Controllers\\Api\\V1\\');
            if (! $own || ! str_starts_with($route->uri(), 'api/')) {
                continue;
            }
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $calls[$method . ' ' . $route->uri()] = $route;
            }
        }
        ksort($calls);

        return $calls;
    }

    public function test_the_list_of_the_apis_the_app_calls_is_the_one_pinned_here(): void
    {
        $this->assertSame(self::APP_CALLS, array_keys($this->appRoutes()));
    }

    public function test_each_api_answers_a_signed_in_user_with_json_and_no_server_error(): void
    {
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\GeneralBanMiddleware::class, \App\Http\Middleware\UpdateLastSeen::class]);
        Sanctum::actingAs(User::factory()->create());

        foreach (self::APP_CALLS as $call) {
            [$method, $uri] = explode(' ', $call, 2);
            $uri = str_replace('/{agency?}', '', $uri);

            $response = $this->json($method, '/' . $uri, []);

            $this->assertLessThan(500, $response->getStatusCode(), "{$call} answered {$response->getStatusCode()}");
            $this->assertNotNull($response->headers->get('content-type'), $call);
            $this->assertStringContainsString('json', (string) $response->headers->get('content-type'), "{$call} did not answer JSON");
        }
    }

    public function test_the_apis_the_provider_calls_are_not_in_the_app_list(): void
    {
        foreach (self::APP_CALLS as $call) {
            foreach (self::SIGNED_BY_THE_PROVIDER as $prefix) {
                $this->assertStringNotContainsString($prefix, explode(' ', $call, 2)[1], $call);
            }
        }
    }
}
