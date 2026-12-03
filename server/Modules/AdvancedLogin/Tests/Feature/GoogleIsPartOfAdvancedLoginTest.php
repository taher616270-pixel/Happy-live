<?php

namespace Modules\AdvancedLogin\Tests\Feature;

use App\Models\User;
use App\Support\Auth\AuthMethodRegistry;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Modules\AdvancedLogin\Services\GoogleAccounts;
use Modules\AdvancedLogin\Services\GoogleLoginMethod;
use Tests\Concerns\LogsInPanelAdministrator;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Sign in with Google is the sign-in feature itself, not an add-on of it (owner, 11-02): one switch (advanced_login), one module, one panel tab
 * with its guide, and an upgrade that keeps the users and the open switch of a server that had login_google as an add-on.
 */
class GoogleIsPartOfAdvancedLoginTest extends TestCase
{
    use DatabaseTransactions;
    use LogsInPanelAdministrator;
    use ProvisionsAdminRbac;

    private function setSwitch(string $slug, ?int $status): void
    {
        DB::table('app_features')->where('slug', $slug)->delete();
        if ($status !== null) {
            DB::table('app_features')->insert(['slug' => $slug, 'name' => $slug, 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
        }
        Cache::forget("app_feature_status_{$slug}");
    }

    private function switchStatus(string $slug): ?int
    {
        $v = DB::table('app_features')->where('slug', $slug)->value('status');

        return $v === null ? null : (int) $v;
    }

    private function retire(): void
    {
        (require base_path('Modules/AdvancedLogin/Database/Migrations/2026_11_02_100000_retire_the_folded_login_google.php'))->up();
        Cache::forget('app_feature_status_advanced_login');
    }

    public function test_there_is_no_login_google_module_and_google_follows_the_advanced_login_switch(): void
    {
        $this->assertDirectoryDoesNotExist(base_path('Modules/LoginGoogle'));
        $this->assertSame('advanced_login', app(GoogleLoginMethod::class)->feature());

        $this->setSwitch('advanced_login', 1);
        $this->assertSame('google', app(AuthMethodRegistry::class)->find('google')?->type());

        $this->setSwitch('advanced_login', 0);
        $this->assertNull(app(AuthMethodRegistry::class)->find('google'), 'closing the sign-in feature closes Google');
    }

    public function test_the_upgrade_keeps_an_open_google_switch_open_and_forgets_the_add_on_row(): void
    {
        $this->setSwitch('login_google', 1);
        $this->setSwitch('advanced_login', null);

        $this->retire();

        $this->assertSame(1, $this->switchStatus('advanced_login'));
        $this->assertNull($this->switchStatus('login_google'));
        $this->retire();
        $this->assertSame(1, $this->switchStatus('advanced_login'), 'running it again changes nothing');
    }

    public function test_the_upgrade_never_touches_a_switch_the_owner_already_has(): void
    {
        $this->setSwitch('login_google', 1);
        $this->setSwitch('advanced_login', 0);
        $this->retire();
        $this->assertSame(0, $this->switchStatus('advanced_login'), 'a closed advanced_login row stays closed');

        $this->setSwitch('login_google', 0);
        $this->setSwitch('advanced_login', null);
        $this->retire();
        $this->assertNull($this->switchStatus('advanced_login'), 'a closed login_google opens nothing');
        $this->assertNull($this->switchStatus('login_google'));
    }

    public function test_a_deleted_account_of_another_google_identity_is_refused_before_it_is_restored(): void
    {
        $email = 'g.' . bin2hex(random_bytes(4)) . '@example.test';
        $old = User::forceCreate(['name' => 'V', 'uid' => 'g-' . bin2hex(random_bytes(4)), 'email' => $email, 'password' => 'x', 'status' => 1, 'google_id' => 'g-original']);
        $old->delete();

        try {
            app(GoogleAccounts::class)->findOrCreate(['name' => 'N'], ['sub' => 'g-stranger', 'email' => $email, 'email_verified' => true]);
            $this->fail('the sign-in of another Google identity took the deleted account');
        } catch (\Exception $e) {
            $this->assertSame('you used this email before', $e->getMessage());
        }

        $this->assertNotNull(User::onlyTrashed()->find($old->id), 'still deleted: the refusal came before the restore');
        $this->assertSame('g-original', User::onlyTrashed()->find($old->id)->google_id);
    }

    public function test_the_identity_wins_over_the_address_when_they_name_two_deleted_accounts(): void
    {
        $email = 'two.' . bin2hex(random_bytes(4)) . '@example.test';
        $byEmail = User::forceCreate(['name' => 'A', 'uid' => 'ga-' . bin2hex(random_bytes(4)), 'email' => $email, 'password' => 'x', 'status' => 1]);
        $byGoogle = User::forceCreate(['name' => 'B', 'uid' => 'gb-' . bin2hex(random_bytes(4)), 'email' => 'b.' . bin2hex(random_bytes(4)) . '@example.test', 'password' => 'x', 'status' => 1, 'google_id' => 'g-mine']);
        $byEmail->delete();
        $byGoogle->delete();

        $user = app(GoogleAccounts::class)->findOrCreate(['name' => 'N'], ['sub' => 'g-mine', 'email' => $email, 'email_verified' => true]);

        $this->assertSame($byGoogle->id, $user->id);
        $this->assertNotNull(User::onlyTrashed()->find($byEmail->id), 'the other deleted account is left alone');
    }

    public function test_the_tab_shows_the_steps_the_key_box_and_a_test_button(): void
    {
        View::share('errors', new ViewErrorBag());
        $html = view('advanced_login::settings.google_login')->render();

        $this->assertStringContainsString('pnl-steps--stacked', $html);
        $this->assertStringContainsString('href="https://console.cloud.google.com/apis/credentials"', $html);
        $this->assertStringContainsString('name="google_client_id"', $html);
        $this->assertStringContainsString('action="' . admin_url('login-methods/google/test') . '"', $html);
        $this->assertLessThan(strpos($html, 'name="google_client_id"'), strpos($html, 'pnl-steps--stacked'), 'the steps come before the box');
    }

    public function test_the_connection_test_says_what_is_wrong_and_never_prints_the_key(): void
    {
        $method = app(GoogleLoginMethod::class);

        \App\Models\Setting::updateOrCreate(['key' => 'google_client_id'], ['value' => '']);
        \App\Helpers\Common::forgetSettingCaches('google_client_id');
        config(['app.google_client_id' => '']);
        $this->assertFalse($method->testConnection()['ok'], 'empty');

        \App\Models\Setting::updateOrCreate(['key' => 'google_client_id'], ['value' => 'not-a-client-id']);
        \App\Helpers\Common::forgetSettingCaches('google_client_id');
        $this->assertFalse($method->testConnection()['ok'], 'wrong shape');

        $id = '123456789012-abcdefghijklmnop.apps.googleusercontent.com';
        \App\Models\Setting::updateOrCreate(['key' => 'google_client_id'], ['value' => $id]);
        \App\Helpers\Common::forgetSettingCaches('google_client_id');
        Http::fake(['www.googleapis.com/*' => Http::response(['keys' => [['kid' => 'k']]], 200)]);
        $ok = $method->testConnection();
        $this->assertTrue($ok['ok']);
        $this->assertStringNotContainsString($id, $ok['message']);

        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['www.googleapis.com/*' => Http::response('no', 503)]);
        $this->assertFalse($method->testConnection()['ok'], 'Google down');
    }

    public function test_the_test_button_posts_to_the_panel_and_flashes_the_answer(): void
    {
        View::share('errors', new ViewErrorBag());
        $this->logInPanelAdministrator();
        \App\Models\Setting::updateOrCreate(['key' => 'google_client_id'], ['value' => '123456789012-abcdefghijklmnop.apps.googleusercontent.com']);
        \App\Helpers\Common::forgetSettingCaches('google_client_id');
        $this->setSwitch('advanced_login', 1);
        Http::fake(['www.googleapis.com/*' => Http::response(['keys' => [['kid' => 'k']]], 200)]);

        $response = $this->post(admin_url('login-methods/google/test'));

        $response->assertRedirect(admin_url('third-party-settings') . '?svc=tp-google_login');
        $this->assertSame('The client ID looks right and Google answers.', session('success')->get('message')[0] ?? null);
        $this->post(admin_url('login-methods/nope/test'))->assertNotFound();
    }
}
