<?php

namespace Tests\Feature\Routes;

use App\Http\Middleware\PreventRequestsDuringMaintenance;
use App\Support\MaintenanceExcept;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use ReflectionProperty;
use Tests\TestCase;

/**
 * The deploy puts the site in maintenance mode around a migration (the deploy). The third-party server-to-server calls that
 * cannot wait for a 503 are exempt in PreventRequestsDuringMaintenance (each feature lists its own callback in MaintenanceExcept). A wildcard there would
 * also exempt the user routes beside them, so this test proves it end to end with the framework's own middleware and a fake maintenance driver
 * (the real one writes storage/framework/down, which a test must never do). The URIs are made-up ones registered here: the features
 * pin their own real callbacks in their own tests.
 *
 * @group deploy
 */
class MaintenanceExceptListTest extends TestCase
{
    private const EXEMPT = 'api/example-provider-callback';

    private array $listBefore = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->listBefore = MaintenanceExcept::all();
        MaintenanceExcept::add(self::EXEMPT);
    }

    protected function tearDown(): void
    {
        $uris = new ReflectionProperty(MaintenanceExcept::class, 'uris');
        $uris->setAccessible(true);
        $uris->setValue(null, $this->listBefore);

        parent::tearDown();
    }

    private function fakeMaintenance(): void
    {
        $this->app->instance(MaintenanceMode::class, new class implements MaintenanceMode {
            public function activate(array $payload): void {}
            public function deactivate(): void {}
            public function active(): bool { return true; }
            public function data(): array { return ['retry' => 60, 'status' => 503, 'secret' => null]; }
        });
    }

    public function test_in_maintenance_a_normal_route_answers_503_and_an_exempt_webhook_reaches_its_own_checks(): void
    {
        $this->fakeMaintenance();

        $this->get('/')->assertStatus(503)->assertHeader('Retry-After');
        $this->postJson('api/broadcasting/auth')->assertStatus(503);
        $this->postJson(self::EXEMPT . '/other')->assertStatus(503);

        $response = $this->postJson(self::EXEMPT);
        $this->assertFalse($response->headers->has('Retry-After') || ($response->getStatusCode() === 503 && $response->json('code') === 'common.unavailable'), self::EXEMPT . " was answered by the maintenance page; its provider would see a 503 (got {$response->getStatusCode()})");
    }
}
