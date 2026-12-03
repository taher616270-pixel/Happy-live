<?php

namespace Modules\AdvancedLogin\Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Support\Auth\AuthMethodRegistry;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Modules\AdvancedLogin\Services\GoogleLoginMethod;
use Modules\AdvancedLogin\Tests\Support\FakesGoogleToken;
use Tests\TestCase;

/**
 * Google has its own on/off inside the sign-in feature (setting google_login_enabled, a select in its panel tab), and an upgrade from a
 * server whose owner had closed the login_google add-on keeps it closed. The test button answers only an account that may edit settings.
 */
class GoogleOwnSwitchTest extends TestCase
{
    use DatabaseTransactions;
    use FakesGoogleToken;
    use \Tests\Concerns\LogsInPanelAdministrator;
    use \Tests\Concerns\ProvisionsAdminRbac;

    private function setting(?string $value): void
    {
        Setting::where('key', 'google_login_enabled')->delete();
        if ($value !== null) {
            Setting::create(['key' => 'google_login_enabled', 'value' => $value]);
        }
        \App\Helpers\Common::forgetSettingCaches('google_login_enabled');
    }

    private function switchRow(string $slug, ?int $status): void
    {
        DB::table('app_features')->where('slug', $slug)->delete();
        if ($status !== null) {
            DB::table('app_features')->insert(['slug' => $slug, 'name' => $slug, 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
        }
        \App\Services\AppFeatureService::forgetStatus($slug);
    }

    public function test_no_setting_means_on_and_only_zero_closes_google(): void
    {
        $this->setting(null);
        $this->assertTrue(GoogleLoginMethod::enabled());
        $this->setting('0');
        $this->assertFalse(GoogleLoginMethod::enabled());
        $this->setting('1');
        $this->assertTrue(GoogleLoginMethod::enabled());
    }

    public function test_a_switched_off_google_is_refused_on_login_and_bind_and_told_to_the_app(): void
    {
        config(['app.google_client_id' => 'configured-for-this-test']);
        $this->switchRow('advanced_login', 1);
        $this->setting('0');
        $sub = 'sub-off-' . uniqid();
        $this->fakeGoogleToken(['sub' => $sub]);

        $r = $this->withHeaders(['X-Device-Token' => 'device-' . uniqid()])->postJson('/api/auth/login', ['type' => 'google', 'id_token' => 'x', 'google_id' => $sub]);
        $r->assertStatus(422);
        app()->setLocale('ar');
        $refused = app(GoogleLoginMethod::class)->authenticate(['id_token' => 'x']);
        $this->assertSame('طريقة الدخول هذه غير متاحة', $refused->getData(true)['message']);
        app()->setLocale('en');
        $this->assertDatabaseMissing('users', ['google_id' => $sub]);

        $user = User::factory()->create(['google_id' => null]);
        $this->withToken($user->createToken('app')->plainTextToken)->postJson('/api/account/bind', ['id_token' => 'x'])->assertStatus(407);
        $this->assertNull($user->fresh()->google_id);

        $this->assertFalse(app(GoogleLoginMethod::class)->clientConfig()['googleLoginEnabled']);
        $this->setting('1');
        $this->assertTrue(app(GoogleLoginMethod::class)->clientConfig()['googleLoginEnabled']);
        $this->assertNotNull(app(AuthMethodRegistry::class)->find('google'));
    }

    public function test_the_tab_has_the_switch_and_the_saver_accepts_its_key(): void
    {
        View::share('errors', new ViewErrorBag());
        $this->setting('0');
        $html = view('advanced_login::settings.google_login')->render();
        $this->assertStringContainsString('name="google_login_enabled"', $html);
        $this->assertMatchesRegularExpression('/<option value="0"\s+selected/', $html);
        $this->assertContains('google_login_enabled', array_column(\App\Admin\Support\PanelSlots::all('settings.third_party_key'), 'key'));
    }

    public function test_the_upgrade_carries_a_closed_login_google_as_a_closed_google_switch(): void
    {
        $migration = require base_path('Modules/AdvancedLogin/Database/Migrations/2026_11_02_100000_retire_the_folded_login_google.php');

        $this->setting(null);
        $this->switchRow('login_google', 0);
        $this->switchRow('advanced_login', 1);
        $migration->up();
        \App\Helpers\Common::forgetSettingCaches('google_login_enabled');
        $this->assertFalse(GoogleLoginMethod::enabled(), 'a closed add-on stays closed after the upgrade');

        $this->setting(null);
        $this->switchRow('login_google', 1);
        $this->switchRow('advanced_login', 1);
        $migration->up();
        \App\Helpers\Common::forgetSettingCaches('google_login_enabled');
        $this->assertTrue(GoogleLoginMethod::enabled(), 'an open add-on leaves Google on');

        $this->setting(null);
        $this->switchRow('login_google', null);
        $migration->up();
        \App\Helpers\Common::forgetSettingCaches('google_login_enabled');
        $this->assertTrue(GoogleLoginMethod::enabled(), 'no add-on row writes nothing');
    }

    public function test_a_google_user_signed_in_before_the_upgrade_keeps_the_session_when_the_upgrade_closes_google(): void
    {
        $user = User::factory()->create(['google_id' => 'g-before-' . uniqid()]);
        $token = $user->createToken('api_token')->plainTextToken;
        $migration = require base_path('Modules/AdvancedLogin/Database/Migrations/2026_11_02_100000_retire_the_folded_login_google.php');
        $this->switchRow('advanced_login', 1);
        $this->switchRow('login_google', 0);

        $migration->up();
        \App\Helpers\Common::forgetSettingCaches('google_login_enabled');

        $this->assertFalse(GoogleLoginMethod::enabled(), 'the upgrade closed Google for new sign-ins');
        $res = $this->withHeaders(['Authorization' => 'Bearer ' . $token])->getJson('/api/my-data');
        $res->assertOk();
        $this->assertTrue((bool) $res->json('data.google_bind'), 'the same session still answers, and still knows the account is linked to Google');
    }

    public function test_the_test_button_refuses_an_account_with_an_unrelated_permission_and_calls_nobody(): void
    {
        View::share('errors', new ViewErrorBag());
        $this->logInPanelAdministrator();
        $this->switchRow('advanced_login', 1);
        Setting::updateOrCreate(['key' => 'google_client_id'], ['value' => '123456789012-abcdefghijklmnop.apps.googleusercontent.com']);
        \App\Helpers\Common::forgetSettingCaches('google_client_id');
        Http::fake(['*' => Http::response(['keys' => [['kid' => 'k']]], 200)]);

        // the same panel account, now holding one permission that has nothing to do with settings
        $adminId = (int) \Encore\Admin\Facades\Admin::guard()->user()->id;
        $roleId = DB::table('admin_roles')->insertGetId(['name' => 'unrelated', 'slug' => 'unrelated-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        $permId = DB::table('admin_permissions')->insertGetId(['name' => 'unrelated', 'slug' => 'edit-unrelated-' . uniqid(), 'http_method' => '', 'http_path' => '*', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->where('user_id', $adminId)->delete();
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permId, 'created_at' => now(), 'updated_at' => now()]);
        \Encore\Admin\Facades\Admin::guard()->login(\App\Models\Admin::find($adminId));

        $r = $this->post(admin_url('login-methods/google/test'));

        $r->assertForbidden();
        Http::assertNothingSent();

    }
}
