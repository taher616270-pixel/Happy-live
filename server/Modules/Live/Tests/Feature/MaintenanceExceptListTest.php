<?php

namespace Modules\Live\Tests\Feature;

use Illuminate\Contracts\Foundation\MaintenanceMode;
use Tests\TestCase;

/**
 * The UTD stream webhooks stay reachable while the deploy has the site in maintenance mode.
 *
 * @group deploy
 */
class MaintenanceExceptListTest extends TestCase
{
    private const EXEMPT = [
        'api/utd-stream-webhook',
        'api/live-utd-stream-webhook',
    ];

    private const BLOCKED = [
        'api/webhook',
        'api/webhook/other',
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
            // the maintenance page carries Retry-After (the fake driver says 60); a handler of its own may answer 503 too, which is not the maintenance page; an api answer of the maintenance page loses that header in the exception handler, so it is told by its code too
            $response = $this->postJson($uri);
            $this->assertFalse($response->headers->has('Retry-After') || ($response->getStatusCode() === 503 && $response->json('code') === 'common.unavailable'), "{$uri} was answered by the maintenance page; its provider would see a 503 (got {$response->getStatusCode()})");
        }
    }
}
