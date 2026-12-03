<?php

namespace Tests\Feature\Middleware;

use App\Http\Kernel;
use App\Http\Middleware\FeatureRouteGuard;
use App\Models\Setting;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Feature Test: App\Http\Middleware\FeatureRouteGuard
 *
 * Background: locking a feature from the panel only hid its icon in the app. The route itself
 * stayed open to anyone who knew the path or decompiled the APK. The reason: the feature keys in the
 * settings table (example_feature_enabled / demo_widget_status /
 * enable_demo_boom / demo_level_enabled) had no gate at all on the API - only demo_a_status and
 * demo_b_status are mirrored to an app_features row.
 *
 * The contract required of the central guard:
 *
 *   - Feature closed (the row exists and is 0) => 403 with the consistent Common::apiResponse
 *     answer (success=false, translated message, data=null).
 *   - Feature open (the row exists and is 1) => normal pass-through.
 *   - Feature **not mentioned** (no row at all) => normal pass-through. The safe default
 *     here is deliberately the reverse of the usual: apps older than most of these rows exist,
 *     and a closed default would have switched off working features for them on the first release.
 *   - A route that belongs to no feature => normal pass-through (not in ROUTE_FEATURE_MAP).
 *   - The read comes from the settings table through the all_settings cache (which
 *     SettingObserver clears on every write) - not from settings.json / the settings() helper.
 *   - No bypass by changing the letter case or percent-encoding the path
 *     (precedent: /admin/auth/user%73/7 got past every guard).
 */
class FeatureRouteGuardTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        // routes registered under the same real prefixes found in
        // FeatureRouteGuard::ROUTE_FEATURE_MAP, with the guard alone (without the rest of
        // the api stack) so the test measures the guard's logic, not the auth.
        Route::middleware(FeatureRouteGuard::class)->group(function () {
            Route::get('/api/example-feature/qa-probe', fn () => response()->json(['ok' => true]));
            Route::get('/api/demo-widget/qa-probe', fn () => response()->json(['ok' => true]));
            Route::get('/api/demo-boom/qa-probe', fn () => response()->json(['ok' => true]));
            Route::get('/api/demo-a/qa/probe', fn () => response()->json(['ok' => true]));

            // a route that belongs to no feature - the settings must never affect it.
            Route::get('/api/qa-unmapped/probe', fn () => response()->json(['ok' => true]));

            // the non-API branch: abort(403) instead of the JSON answer.
            Route::get('/qa-feature-guard/web', fn () => response('ok'));
        });
    }

    /** writes a settings key the way the panel does (AppFeatureController::toggleSetting). */
    private function setSetting(string $key, string $value): void
    {
        Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget('all_settings');
    }

    /** (4) a route that belongs to no feature => never affected, even when everything is closed. */
    public function test_unmapped_route_is_never_touched(): void
    {
        $this->setSetting('example_feature_enabled', '0');
        $this->setSetting('demo_widget_status', '0');

        $this->getJson('/api/qa-unmapped/probe')
            ->assertStatus(200)
            ->assertJson(['ok' => true]);
    }

    /**
     * (9) wiring contract: the guard must stay mounted on the whole 'api' group. If someone
     * removes it, every feature route comes back exposed without any other test failing.
     */
    public function test_guard_is_wired_into_the_api_middleware_group(): void
    {
        $kernel = app(Kernel::class);

        $reflection = new \ReflectionProperty($kernel, 'middlewareGroups');
        $reflection->setAccessible(true);
        $groups = $reflection->getValue($kernel);

        $this->assertContains(
            FeatureRouteGuard::class,
            $groups['api'],
            'FeatureRouteGuard was removed from the api group - every feature route is exposed again.'
        );
    }
}
