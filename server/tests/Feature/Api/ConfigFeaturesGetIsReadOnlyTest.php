<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\IsolatesAppSettingsFile;
use Tests\TestCase;

/**
 * GET config/features answers the `features` key of app-check without a token and without a write: the client-builds guard reads it, and a build
 * must never write on a client's server (app-check writes the app's version rows into `settings`).
 */
final class ConfigFeaturesGetIsReadOnlyTest extends TestCase
{
    use DatabaseTransactions, IsolatesAppSettingsFile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->backupAppSettingsFiles('{}');
        Cache::flush();
    }

    protected function tearDown(): void
    {
        $this->restoreAppSettingsFiles();
        parent::tearDown();
    }

    public function test_it_answers_the_features_of_app_check_with_nothing_else(): void
    {
        $viaCheck = $this->postJson('api/config/app-check', ['OS' => 'Android', 'version' => 50, 'version_name' => '1.0.50'])->assertOk()->json('features');

        $res = $this->getJson('api/config/features')->assertOk();

        $this->assertSame(['features'], array_keys($res->json()));
        $this->assertSame($viaCheck, $res->json('features'));
        $this->assertStringNotContainsString('utd_stream_app_key', $res->getContent());
    }

    public function test_it_writes_nothing(): void
    {
        $writes = [];
        DB::listen(static function ($q) use (&$writes): void {
            if (! preg_match('/^\s*(select|show|set|pragma)\b/i', $q->sql)) {
                $writes[] = $q->sql;
            }
        });
        $before = DB::table('settings')->orderBy('key')->get()->toJson();

        $this->getJson('api/config/features')->assertOk();

        $this->assertSame([], $writes, 'a read-only endpoint wrote');
        $this->assertSame($before, DB::table('settings')->orderBy('key')->get()->toJson());
    }

    public function test_it_is_public_and_throttled_like_the_rest_of_config(): void
    {
        $router = $this->app->make('router');
        $resolve = fn (string $uri, string $method): array => array_map(
            'strval',
            $router->gatherRouteMiddleware(Route::getRoutes()->match(\Illuminate\Http\Request::create($uri, $method))),
        );
        $mw = $resolve('/api/config/features', 'GET');

        $this->assertNotContains('auth:sanctum', $mw);
        $this->assertNotEmpty(array_filter($mw, static fn (string $m): bool => str_contains($m, 'ThrottleRequests') || str_starts_with($m, 'throttle')), 'no throttle on the route');
        $this->assertSame($resolve('/api/config/app-check', 'POST'), $mw);
    }
}
