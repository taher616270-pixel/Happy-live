<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Http\Controllers\AppSettingsController;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\IsolatesAppSettingsFile;
use Tests\Concerns\LogsInPanelAdministrator;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * POST api/config/app-check is the open endpoint of every phone (no login). It used to write {os}_current_version and {os}_version_names from
 * whatever number and name a caller sent, and a panel route resolved a name back to a code with that map (array_search): one request with version=1
 * and the name of the next release, and the minimum became that code, which with the force-update switch on locks every user out or lifts the force.
 *
 * Pinned here: the app-check writes no setting, for a caller with no login and for a signed-in user alike; no route or method turns a name into
 * a minimum; the minimum is what the admin saves, as a code, in android-setting / ios-setting / huawi-setting.
 */
final class AppCheckWritesNoSettingTest extends TestCase
{
    use DatabaseTransactions;
    use IsolatesAppSettingsFile;
    use LogsInPanelAdministrator;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->backupAppSettingsFiles((string) json_encode([
            'android_current_version' => 40, 'android_min_version' => 30, 'android_update_required' => 1,
            'android_link' => 'https://play.example/app',
        ]));
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
            \Illuminate\Routing\Middleware\ThrottleRequests::class,
        ]);
    }

    protected function tearDown(): void
    {
        $this->restoreAppSettingsFiles();
        parent::tearDown();
    }

    public function test_an_anonymous_app_check_writes_no_setting(): void
    {
        $this->postJson('api/config/app-check', ['OS' => 'Android', 'version' => 999999, 'version_name' => '9.9.9'])->assertOk();

        $this->assertSame(40, (int) settings()->get('android_current_version'));
        $this->assertNull(settings()->get('android_version_names'));
        $this->assertNull(settings()->get('android_current_version_name'));
    }

    public function test_a_signed_in_user_cannot_plant_a_build_name_the_old_code_in_the_minimum_could_resolve(): void
    {
        \Laravel\Sanctum\Sanctum::actingAs(\App\Models\User::factory()->create());

        foreach (['Android', 'IOS', 'Huawei'] as $os) {
            $this->postJson('api/config/app-check', ['OS' => $os, 'version' => 1, 'version_name' => '2.0.0'])->assertOk();
            $this->postJson('api/config/app-check', ['OS' => $os, 'version' => 38, 'version_name' => '1.4.0'])->assertOk();
        }
        for ($i = 1; $i <= 250; $i++) {
            $this->postJson('api/config/app-check', ['OS' => 'Android', 'version' => $i, 'version_name' => "9.$i.0"])->assertOk();
        }

        foreach (['android', 'ios', 'huawei'] as $os) {
            $this->assertNull(settings()->get($os . '_version_names'), $os . ': a user\'s build name is stored nowhere');
            $this->assertNull(settings()->get($os . '_current_version_name'));
        }
        $this->assertSame(40, (int) settings()->get('android_current_version'));
        $this->assertSame(30, (int) settings()->get('android_min_version'));
        $this->assertSame(1, (int) settings()->get('android_update_required'));
    }

    public function test_no_route_or_method_turns_a_name_into_a_minimum(): void
    {
        foreach (\Illuminate\Support\Facades\Route::getRoutes() as $route) {
            $this->assertStringNotContainsString('postAddSitin', $route->uri() . ' ' . $route->getActionName());
        }
        $this->assertFalse(method_exists(\App\Http\Controllers\AppSettingsController::class, 'postAddSitin'));
        $this->assertFalse(method_exists(\App\Http\Controllers\AppSettingsController::class, 'resolveVersionCode'));
        $this->assertFalse(method_exists(\App\Http\Controllers\VersionController::class, 'rememberBuildName'));
    }

    public function test_the_admin_saves_the_minimum_as_the_number_he_typed(): void
    {
        $this->logInPanelAdministrator();
        $request = Request::create('/admin/android-setting', 'POST', [
            'android_min_version' => '38', 'android_current_version' => '40', 'android_update_required' => 1, 'android_link' => 'https://play.example/app',
        ]);
        $this->app->instance('request', $request);
        app(AppSettingsController::class)->android($request);

        $this->assertSame(38, (int) settings()->get('android_min_version'));
        $this->assertSame(40, (int) settings()->get('android_current_version'));
    }

    public function test_a_poisoned_stored_name_map_changes_no_answer(): void
    {
        $answers = function (): array {
            Cache::flush();
            Cache::put('all_settings', collect([(object) ['key' => 'android_link', 'value' => 'https://play.example/app']]));
            $out = [];
            foreach ([25, 30, 35, 999999] as $v) {
                $r = $this->postJson('api/config/app-check', ['OS' => 'Android', 'version' => $v, 'version_name' => '1.0.59'])->assertOk()->json();
                $out[$v] = [$r['is_last_version'], $r['is_force']];
            }
            return [$out, settings()->get('android_min_version'), settings()->get('android_current_version')];
        };

        $clean = $answers();
        settings()->set('android_version_names', json_encode(['999999' => '1.0.59', '25' => '1.0.59', '35' => '1.0.59', '1' => '2.0.0']));
        settings()->set('android_current_version_name', '1.0.59');

        $this->assertSame($clean, $answers());
        $this->assertSame([false, true], $clean[0][25]);
        $this->assertSame([true, false], $clean[0][35]);
    }
}
