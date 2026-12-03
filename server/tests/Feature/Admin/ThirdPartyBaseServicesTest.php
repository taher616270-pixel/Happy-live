<?php

namespace Tests\Feature\Admin;

use App\Admin\Controllers\NotificationSettingsController;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Tests\Concerns\LogsInPanelAdministrator;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Items 4-6, the base services of Third Party, each one kit card closed by its save bar:
 *  4. Notification Settings: the provider (Firebase only for now) and Firebase's credentials in ONE form; the
 *     service account is a password box that is never filled.
 *  5. Crash reporting (Firebase Crashlytics) stays base: every per-platform field in one card, one Save; the database URL lives once.
 *  6. Email Settings: the whole mail server (driver, host, port, encryption, username, password, from address
 *     and name) saved by its one writer, the password write-only, a test email, and the OTP confirmation under a clear label - the platform
 *     administrator alone changes it.
 */
class ThirdPartyBaseServicesTest extends TestCase
{
    use DatabaseTransactions;
    use LogsInPanelAdministrator;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        View::share('errors', new ViewErrorBag());
    }

    private function tab(string $svc): string
    {
        $this->app->instance('request', Request::create('/admin/third-party-settings', 'GET', ['svc' => $svc]));

        return view('admin.settings.third_party', NotificationSettingsController::cardData())->render();
    }

    private function storeMail(array $values): void
    {
        \App\Helpers\Common::withGuardedKeyWrite(function () use ($values): void {
            foreach ($values as $key => $value) {
                (new SettingsService())->set($key, $value);
            }
        });
        foreach (array_keys($values) as $key) {
            SettingsService::forgetSettingCaches($key);
        }
    }

    public function test_the_email_settings_hold_the_whole_mail_server_and_never_echo_the_password(): void
    {
        $this->logInPanelAdministrator();
        $this->storeMail(['smtp_host' => 'smtp.example.test', 'smtp_password_enc' => Crypt::encryptString('S3CRET-PW-6'), 'mail_from_address' => 'no-reply@example.test']);
        $html = $this->tab('tpEmail');

        $this->assertMatchesRegularExpression('#aria-selected="true" class="pnl-tab is-active"><i class="fa fa-envelope"></i><span>Email Settings</span>#', $html);
        $this->assertSame('إعدادات البريد الإلكتروني', json_decode((string) file_get_contents(resource_path('lang/ar.json')), true)['Email Settings']);
        foreach (['mail_driver', 'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_username', 'smtp_password', 'mail_from_address', 'mail_from_name', 'email_register_verification', 'test_to'] as $field) {
            $this->assertStringContainsString('name="' . $field . '"', $html, "the {$field} field");
        }
        $this->assertStringContainsString('value="smtp.example.test"', $html);
        $this->assertMatchesRegularExpression('#<input type="password" id="smtp_password" name="smtp_password" value=""#', $html, 'the password box is never filled');
        $this->assertStringNotContainsString('S3CRET-PW-6', $html);
        $this->assertStringNotContainsString(\App\Helpers\Common::getSettingValue('smtp_password_enc') ?: 'never-there', $html, 'not even encrypted');
        $this->assertStringContainsString('Confirm the email with an OTP code sent to it on sign-up', $html);
        $this->assertStringNotContainsString('Confirm email on sign-up', $html, 'the old unclear label is gone');
        $this->assertSame('تأكيد البريد الإلكتروني برمز OTP يُرسل إليه عند التسجيل', json_decode((string) file_get_contents(resource_path('lang/ar.json')), true)['Confirm the email with an OTP code sent to it on sign-up']);
        $this->assertStringContainsString('action="' . admin_url('mail-settings/test') . '"', $html, 'a test email');
        $this->assertStringContainsString('class="pnl-savebar pnl-savebar--attached"', $html);
    }

    public function test_pusher_is_a_third_party_tab_saved_by_its_own_form_and_the_old_realtime_link_leads_to_it(): void
    {
        $this->logInPanelAdministrator();
        $html = $this->tab('tpPusher');

        $this->assertMatchesRegularExpression('#class="pnl-tab is-active"><i class="fa fa-bolt"></i><span>Pusher</span>#', $html);
        foreach (['pusher_app_id', 'pusher_key', 'pusher_secret', 'pusher_cluster'] as $field) {
            $this->assertStringContainsString('name="' . $field . '"', $html, "the {$field} field");
        }
        $this->assertStringContainsString('action="' . route('admin.update-third-party-settings') . '"', $html);
        $this->assertStringContainsString('svc=tpPusher', $html);
        $this->assertSame('Pusher', json_decode((string) file_get_contents(resource_path('lang/ar.json')), true)['Pusher']);
        $this->assertStringNotContainsString('realtimeSettings', view('admin.settings_new', ['settings' => [], 'isThemeEnabled' => 0])->render(), 'General Settings no longer carries the tab');

        $request = Request::create('/admin/settings', 'GET', ['tab' => 'realtimeSettings']);
        $this->app->instance('request', $request);
        $response = app(\App\Admin\Controllers\SettingController::class)->index(new \Encore\Admin\Layout\Content());
        $this->assertSame(admin_url('third-party-settings') . '?svc=tpPusher', $response->getTargetUrl());
    }

    public function test_the_third_party_saver_writes_the_pusher_keys_and_keeps_the_secret_on_a_blank_box(): void
    {
        $this->logInPanelAdministrator();
        $save = function (array $payload) {
            $request = Request::create('/admin/update-third-party-settings', 'POST', $payload + ['redirect_to' => admin_url('third-party-settings') . '?svc=tpPusher']);
            $this->app->instance('request', $request);

            return app(\App\Http\Controllers\Api\V1\ConfigController::class)->updateThirdPartySettings($request);
        };

        $save(['pusher_app_id' => '123', 'pusher_key' => 'k', 'pusher_secret' => 'S-1', 'pusher_cluster' => 'eu']);
        $this->assertSame('S-1', \App\Services\SettingsService::getSettingValue('pusher_secret'));
        $this->assertSame('eu', \App\Services\SettingsService::getSettingValue('pusher_cluster'));

        $save(['pusher_app_id' => '123', 'pusher_key' => 'k2', 'pusher_secret' => '', 'pusher_cluster' => 'mt1']);
        $this->assertSame('S-1', \App\Services\SettingsService::getSettingValue('pusher_secret'), 'a blank secret box keeps the saved one');
        $this->assertSame('mt1', \App\Services\SettingsService::getSettingValue('pusher_cluster'));
    }

    public function test_a_blank_encryption_master_key_box_keeps_the_saved_key(): void
    {
        $this->logInPanelAdministrator();
        $save = function (array $payload) {
            $request = Request::create('/admin/update-third-party-settings', 'POST', $payload + ['redirect_to' => admin_url('third-party-settings') . '?svc=tpPusher']);
            $this->app->instance('request', $request);

            return app(\App\Http\Controllers\Api\V1\ConfigController::class)->updateThirdPartySettings($request);
        };
        $key = base64_encode(str_repeat('m', 32));

        $save(['pusher_app_id' => '123', 'pusher_key' => 'k', 'pusher_secret' => 'S-1', 'pusher_cluster' => 'eu', 'pusher_encryption_master_key' => $key]);
        $this->assertSame($key, \App\Services\SettingsService::getSettingValue('pusher_encryption_master_key'));

        // the box is never shown again, so a later save of the other fields posts it empty (and as null once the middleware turned '' into null)
        $save(['pusher_app_id' => '123', 'pusher_key' => 'k2', 'pusher_secret' => '', 'pusher_cluster' => 'mt1', 'pusher_encryption_master_key' => '']);
        $this->assertSame($key, \App\Services\SettingsService::getSettingValue('pusher_encryption_master_key'), 'a blank box keeps the saved key');
        $this->assertSame('mt1', \App\Services\SettingsService::getSettingValue('pusher_cluster'));

        $save(['pusher_app_id' => '123', 'pusher_key' => 'k2', 'pusher_secret' => '', 'pusher_cluster' => 'mt1', 'pusher_encryption_master_key' => null]);
        $this->assertSame($key, \App\Services\SettingsService::getSettingValue('pusher_encryption_master_key'), 'a null box keeps it too');
    }

    public function test_a_bad_encryption_master_key_is_refused_with_a_translated_error_and_nothing_is_saved(): void
    {
        $this->logInPanelAdministrator();
        $save = function (array $payload) {
            $request = Request::create('/admin/update-third-party-settings', 'POST', $payload + ['redirect_to' => admin_url('third-party-settings') . '?svc=tpPusher'], [], [], ['HTTP_ACCEPT' => 'application/json']);
            $this->app->instance('request', $request);

            return app(\App\Http\Controllers\Api\V1\ConfigController::class)->updateThirdPartySettings($request);
        };
        $good = base64_encode(str_repeat('g', 32));
        $save(['pusher_app_id' => '1', 'pusher_key' => 'k', 'pusher_secret' => 'S-1', 'pusher_cluster' => 'eu', 'pusher_encryption_master_key' => $good]);

        foreach ([base64_encode('too short'), 'not base64 at all !!', base64_encode(str_repeat('x', 33)), base64_encode(str_repeat('x', 31))] as $bad) {
            $response = $save(['pusher_app_id' => '1', 'pusher_key' => 'k', 'pusher_secret' => 'S-2', 'pusher_cluster' => 'mt1', 'pusher_encryption_master_key' => $bad]);

            $this->assertSame(422, $response->getStatusCode(), $bad);
            $this->assertStringContainsString('32 bytes', $response->getData(true)['message']);
            $this->assertSame($good, \App\Services\SettingsService::getSettingValue('pusher_encryption_master_key'), 'the saved key is untouched');
            $this->assertSame('eu', \App\Services\SettingsService::getSettingValue('pusher_cluster'), 'the other fields of the same form were not saved either');
            $this->assertSame('S-1', \App\Services\SettingsService::getSettingValue('pusher_secret'));
        }

        $other = base64_encode(str_repeat('n', 32));
        $save(['pusher_app_id' => '1', 'pusher_key' => 'k', 'pusher_secret' => 'S-3', 'pusher_cluster' => 'mt1', 'pusher_encryption_master_key' => $other]);
        $this->assertSame($other, \App\Services\SettingsService::getSettingValue('pusher_encryption_master_key'), 'a valid key is saved');

        $ar = json_decode((string) file_get_contents(resource_path('lang/ar.json')), true);
        $en = json_decode((string) file_get_contents(resource_path('lang/en.json')), true);
        $message = 'The encryption master key must be base64 text that decodes to exactly 32 bytes (for example the output of: openssl rand -base64 32). Nothing was saved.';
        $this->assertSame($message, $en[$message]);
        $this->assertNotSame($message, $ar[$message], 'it has an Arabic text');
    }

    public function test_the_firebase_tab_has_the_web_push_key_with_its_explanation_and_saves_it(): void
    {
        $this->logInPanelAdministrator();
        $html = $this->tab('tpFirebaseApp');

        $this->assertStringContainsString('name="firebase_app_web_vapid_key"', $html);
        $this->assertStringContainsString('Web Push certificates', $html, 'the hint says where to find the key');
        $ar = json_decode((string) file_get_contents(resource_path('lang/ar.json')), true);
        $this->assertSame('Web — Push key (VAPID)', $ar['Web — Push key (VAPID)'], 'a kept field name stays English');
        $hint = 'Needed for the panel bell to reach a closed browser: Firebase console, Project settings, Cloud Messaging, Web Push certificates, Generate key pair, then copy the Key pair here. The API key, App ID, Sender ID and Project ID above must be filled too. Without them the bell still updates whenever a page opens.';
        $this->assertNotSame($hint, $ar[$hint], 'the explanation is translated');

        $request = Request::create('/admin/update-third-party-settings', 'POST', ['firebase_app_web_vapid_key' => 'BNsaved', 'redirect_to' => admin_url('third-party-settings') . '?svc=tpFirebaseApp']);
        $this->app->instance('request', $request);
        app(\App\Http\Controllers\Api\V1\ConfigController::class)->updateThirdPartySettings($request);

        $this->assertSame('BNsaved', SettingsService::getSettingValue('firebase_app_web_vapid_key'));
    }
}
