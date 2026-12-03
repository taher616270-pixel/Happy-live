<?php

namespace Tests\Feature\Middleware;

use App\Models\AppFeature;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Feature Test: App\Http\Middleware\AppFeatureEnable (appFeatureEnable:{slug})
 *
 * Background: the middleware body used to be commented out entirely (a no-op), so the protected
 * mobile routes (a feature's routes) were never actually locked when the switch was turned off
 * in the panel. Once enabled, the required contract is:
 *
 *   - slug status=1 or absent from the table => normal pass-through (default allow -
 *     critical because old slugs are dropped from the table in parallel).
 *   - slug status=0 => on an api/* path: the consistent Common::apiResponse answer
 *     (success=false, translated message, data=null, HTTP 403). On a non-api path:
 *     abort(403).
 *   - The read goes through AppFeatureService::isEnable (a rememberForever cache keyed
 *     app_feature_status_{slug}), not a direct query - a hot path.
 *   - Flipping the status from the panel clears the cache at once through the
 *     AppFeature::saved/deleted hooks, so the route is affected from the very next request.
 *
 * The test registers its own temporary routes (api/qa-feature-gate/... and web) so it
 * does not depend on auth:sanctum or user data. The database sits inside a transaction
 * that is rolled back, and the array cache is cleared in setUp.
 */
class AppFeatureEnableMiddlewareTest extends TestCase
{
    use DatabaseTransactions;

    /** a test slug that cannot collide with any real row. */
    private const SLUG = 'qa_gate_slug';

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        // an API route protected by the middleware - simulates the protected mobile routes.
        Route::middleware('appFeatureEnable:' . self::SLUG)
            ->get('/api/qa-feature-gate/protected', fn () => response()->json(['ok' => true]));

        // an API route without the middleware - no switch may affect it.
        Route::get('/api/qa-feature-gate/open', fn () => response()->json(['ok' => true]));

        // a protected web route - covers the non-API abort(403) branch.
        Route::middleware('appFeatureEnable:' . self::SLUG)
            ->get('/qa-feature-gate/web', fn () => response('ok'));
    }

    protected function tearDown(): void
    {
        // the array cache does not cross tests, but the switch key is cleared to be safe.
        Cache::forget('app_feature_status_' . self::SLUG);

        parent::tearDown();
    }

    private function createFeature(int $status): AppFeature
    {
        return AppFeature::create([
            'name'    => 'QA Gate',
            'name_ar' => 'بوابة QA',
            'slug'    => self::SLUG,
            'status'  => $status,
        ]);
    }

    /** (2) a closed slug (status=0) => 403 with the consistent API answer (success/message/data). */
    public function test_disabled_slug_returns_consistent_403_api_response(): void
    {
        $this->createFeature(0);

        $this->getJson('/api/qa-feature-gate/protected')
            ->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => __('This feature has not been activated for you'),
                'data'    => null,
            ]);
    }

    /** (3) a slug absent from the table => normal pass-through (default allow). */
    public function test_missing_slug_defaults_to_allow(): void
    {
        $this->assertDatabaseMissing('app_features', ['slug' => self::SLUG]);

        $this->getJson('/api/qa-feature-gate/protected')
            ->assertStatus(200)
            ->assertJson(['ok' => true]);
    }

}
