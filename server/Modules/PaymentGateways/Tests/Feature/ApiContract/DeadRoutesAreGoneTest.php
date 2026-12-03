<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\ApiContract;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Six routes no app, no admin screen and no gateway ever called in the 30 days the access log covers (and the app tree has not called since
 * 2025-2026) are removed with their controller methods: they answer 404, not 401 (the route is not there at all).
 */
final class DeadRoutesAreGoneTest extends TestCase
{
    /** @return array<string, array{0: string, 1: string}> */
    public static function deadRoutes(): array
    {
        return [
            'user purchase report' => ['GET', 'api/coins/user-report'],
            'agency purchase report' => ['GET', 'api/coins/shipping-agency-report'],
            'second charge-coins history' => ['POST', 'api/user-charge-coinsII'],
            'list of charging agents' => ['GET', 'api/users/charger_agency'],
            'dollar charge history by type' => ['POST', 'api/agencies/charges-history'],
            'agent picks his payment methods' => ['POST', 'api/payment-gateway/select-payment-get-way'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('deadRoutes')]
    public function test_the_route_is_not_registered_and_answers_404(string $verb, string $uri): void
    {
        $registered = collect(Route::getRoutes()->getRoutes())->contains(fn ($r) => $r->uri() === $uri && in_array($verb, $r->methods(), true));
        $this->assertFalse($registered, "{$verb} {$uri} is still routed");

        $this->json($verb, '/' . $uri)->assertNotFound();
    }

    public function test_the_live_neighbours_stay(): void
    {
        $uris = collect(Route::getRoutes()->getRoutes())->map(fn ($r) => $r->uri())->all();

        foreach (['api/search/charges', 'api/payment-gateway', 'api/user-charge-coins', 'api/charge_history', 'api/agencies/charge_to', 'api/coins/buyCoins'] as $uri) {
            $this->assertContains($uri, $uris, "{$uri} is gone");
        }
    }
}
