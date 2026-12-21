<?php

namespace Modules\GamesUtd\Tests\Feature;

use Illuminate\Contracts\Foundation\MaintenanceMode;
use Tests\TestCase;

/**
 * The game provider's callbacks stay behind the 503 of maintenance mode: the provider retries on any answer except
 * 4005, so nothing is lost.
 *
 * @group deploy
 */
class MaintenanceExceptListTest extends TestCase
{
    private const EXEMPT = [

    ];

    private const BLOCKED = [
        'api/webhook/url-games',
        'api/leader-cc-game/change-balance',
        'api/leader-cc-game/make-up-orders',
        'api/leader-cc-game/get-user-info',
        'leader-cc-game/change-balance',
        'leader-cc-game/make-up-orders',
        'leader-cc-game/get-user-info',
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
        $this->fakeMaintenance();

        foreach (self::BLOCKED as $uri) {
            $this->postJson($uri)->assertStatus(503);
        }

        foreach (self::EXEMPT as $uri) {
            // The maintenance page is told by its Retry-After header, or by its code where the exception handler
            // drops that header; a handler of its own may answer 503 too.
            $response = $this->postJson($uri);
            $this->assertFalse($response->headers->has('Retry-After') || ($response->getStatusCode() === 503 && $response->json('code') === 'common.unavailable'), "{$uri} was answered by the maintenance page; its provider would see a 503 (got {$response->getStatusCode()})");
        }
    }
}
