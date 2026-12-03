<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Helpers\Common;
use App\Mail\AuthCodeMail;
use App\Mail\MailSettingsTestMail;
use App\Models\Admin;
use App\Models\Setting;
use App\Models\User;
use App\Services\Auth\EmailPasswordLogin;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Tests\Concerns\LogsInPanelAdministrator;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The OTP confirmation of a new email account is ON only over a mail server that really delivered a test email:
 *  - turning it on with no server, with the log-only driver, or with a server that refuses, is refused and nothing is saved;
 *  - changing or removing the server while it is on is refused the same way (the working one stays);
 *  - at sign-up / reset a mail server that is not deliverable, or that fails, answers a clear 503 (never a screen waiting for a code);
 *  - the app is not told the email recovery works when it cannot deliver.
 * A failing server is a real one: nothing listens on 127.0.0.1:1, so the connection is refused (Mail is not faked in those tests).
 */
final class EmailOtpGateTest extends TestCase
{
    use DatabaseTransactions;
    use LogsInPanelAdministrator;
    use ProvisionsAdminRbac;

    private const GOOD = ['mail_driver' => 'smtp', 'smtp_host' => 'smtp.example.test', 'smtp_port' => '587', 'mail_from_address' => 'no-reply@example.test'];

    private const REFUSING = ['mail_driver' => 'smtp', 'smtp_host' => '127.0.0.1', 'smtp_port' => '1', 'smtp_encryption' => 'none', 'mail_from_address' => 'no-reply@example.test'];

    protected function setUp(): void
    {
        parent::setUp();
        View::share('errors', new ViewErrorBag());
        Cache::forget('email-auth:send-down');
        $admin = $this->logInPanelAdministrator();
        DB::table('admin_users')->where('id', $admin->id)->update(['email' => 'owner.otp@example.test']);
        \Encore\Admin\Facades\Admin::guard()->login(Admin::find($admin->id));
        $this->store(['mail_driver' => '', 'smtp_host' => '', 'smtp_port' => '', 'smtp_encryption' => '', 'mail_from_address' => '', 'smtp_password_enc' => '']);
        $this->store(['email_register_verification' => '0'], false);
        config(['mail.mailers.smtp.host' => '', 'mail.from.address' => '']);
    }

    private function store(array $values, bool $guarded = true): void
    {
        $write = function () use ($values): void {
            foreach ($values as $key => $value) {
                Setting::updateOrCreate(['key' => $key], ['value' => $value]);
                SettingsService::forgetSettingCaches($key);
            }
        };
        $guarded ? Common::withGuardedKeyWrite($write) : $write();
    }

    private function stored(string $key): string
    {
        SettingsService::forgetSettingCaches($key);

        return (string) (SettingsService::getSettingValue($key) ?? '');
    }

    /** the Email Settings form as the panel posts it */
    private function save(array $form): \Illuminate\Testing\TestResponse
    {
        return $this->post(admin_url('mail-settings/save'), $form);
    }

    private function formFor(array $settings, string $otp): array
    {
        return ['email_register_verification' => $otp, 'mail_driver' => $settings['mail_driver'] ?? 'smtp', 'smtp_host' => $settings['smtp_host'] ?? '',
            'smtp_port' => $settings['smtp_port'] ?? '', 'smtp_encryption' => $settings['smtp_encryption'] ?? 'tls', 'mail_from_address' => $settings['mail_from_address'] ?? ''];
    }

    private function flashedError(): string
    {
        return (string) json_encode(session('toastr') ?? session()->all(), JSON_UNESCAPED_UNICODE);
    }

    public function test_otp_cannot_be_turned_on_when_no_mail_server_is_set_up(): void
    {
        Mail::fake();

        $this->save($this->formFor([], '1'));

        $this->assertSame('0', $this->stored('email_register_verification'));
        $this->assertSame('', $this->stored('smtp_host'), 'nothing was saved');
        Mail::assertNothingSent();
    }

    public function test_otp_cannot_be_turned_on_over_the_log_only_driver(): void
    {
        Mail::fake();

        $this->save($this->formFor(['mail_driver' => 'log', 'mail_from_address' => 'no-reply@example.test'], '1'));

        $this->assertSame('0', $this->stored('email_register_verification'));
        $this->assertSame('', $this->stored('mail_driver'), 'the log driver was not saved either');
        Mail::assertNothingSent();
    }

    public function test_otp_cannot_be_turned_on_when_the_server_refuses_the_test_email(): void
    {
        $this->save($this->formFor(self::REFUSING, '1'));

        $this->assertSame('0', $this->stored('email_register_verification'));
        $this->assertSame('', $this->stored('smtp_host'), 'a server that does not deliver is not saved');
    }

    public function test_otp_turns_on_after_a_real_test_email_reaches_the_administrator(): void
    {
        Mail::fake();

        $this->save($this->formFor(self::GOOD, '1'));

        $this->assertSame('1', $this->stored('email_register_verification'));
        $this->assertSame('smtp.example.test', $this->stored('smtp_host'));
        Mail::assertSent(MailSettingsTestMail::class, fn ($mail) => $mail->hasTo('owner.otp@example.test'));
    }

    public function test_changing_the_server_while_otp_is_on_to_one_that_fails_keeps_the_working_one(): void
    {
        Mail::fake();
        $this->save($this->formFor(self::GOOD, '1'));
        $this->assertSame('1', $this->stored('email_register_verification'));
        Mail::clearResolvedInstances();   // the real mailer from here on: the refusing server really refuses
        $this->app->forgetInstance('mail.manager');

        $this->save($this->formFor(self::REFUSING, '1'));

        $this->assertSame('smtp.example.test', $this->stored('smtp_host'), 'the broken server was not saved');
        $this->assertSame('1', $this->stored('email_register_verification'), 'and the confirmation did not drop silently');
    }

    public function test_switching_to_the_log_driver_while_otp_is_on_is_refused(): void
    {
        Mail::fake();
        $this->save($this->formFor(self::GOOD, '1'));

        // the form does not carry the OTP field here: the stored switch (on) is what counts
        $form = $this->formFor(['mail_driver' => 'log', 'mail_from_address' => 'no-reply@example.test'], '1');
        unset($form['email_register_verification']);
        $this->save($form);

        $this->assertSame('smtp', $this->stored('mail_driver'));
        $this->assertSame('1', $this->stored('email_register_verification'));
    }

    public function test_with_otp_off_the_server_saves_without_any_test_email(): void
    {
        Mail::fake();

        $this->save($this->formFor(self::REFUSING, '0'));

        $this->assertSame('127.0.0.1', $this->stored('smtp_host'));
        Mail::assertNothingSent();
    }

    public function test_the_page_warns_when_otp_is_on_but_the_server_cannot_send(): void
    {
        $this->store(['email_register_verification' => '1', 'mail_driver' => 'log', 'mail_from_address' => 'no-reply@example.test']);
        $this->app->instance('request', \Illuminate\Http\Request::create('/admin/third-party-settings', 'GET', ['svc' => 'tpEmail']));

        $html = view('admin.mail.settings')->render();

        $this->assertStringContainsString(__('The OTP confirmation is on but the mail server cannot send: new accounts and password resets are refused until you fix the server or turn the confirmation off.'), $html);
        $this->assertStringContainsString('pnl-alert--danger', $html);
    }

    public function test_signup_with_otp_on_and_the_log_driver_answers_email_not_configured_and_issues_no_code(): void
    {
        Mail::fake();
        $this->store(['email_register_verification' => '1', 'mail_driver' => 'log', 'mail_from_address' => 'no-reply@example.test']);

        $response = $this->withHeaders(['X-Device-Token' => 'qa-otp-gate'])->postJson('/api/auth/email/register', ['email' => 'new.otp1@example.test', 'password' => 'Correct-Horse-1']);

        $response->assertStatus(503);
        $this->assertSame(0, DB::table('auth_email_codes')->where('email', 'new.otp1@example.test')->count());
        Mail::assertNotSent(AuthCodeMail::class);
    }

    public function test_signup_when_the_send_fails_answers_a_clear_503_not_a_wait_and_the_next_caller_gets_the_same_at_once(): void
    {
        $this->store(self::REFUSING);
        $this->store(['email_register_verification' => '1'], false);
        User::forceCreate(['name' => 'E', 'uid' => 'otp-' . bin2hex(random_bytes(4)), 'email' => 'taken.otp@example.test', 'password' => 'Correct-Horse-1', 'status' => 1]);

        $first = $this->withHeaders(['X-Device-Token' => 'qa-otp-gate'])->postJson('/api/auth/email/register', ['email' => 'new.otp2@example.test', 'password' => 'Correct-Horse-1']);
        $existing = $this->withHeaders(['X-Device-Token' => 'qa-otp-gate'])->postJson('/api/auth/email/register', ['email' => 'taken.otp@example.test', 'password' => 'Correct-Horse-1']);

        $first->assertStatus(503);
        $this->assertSame('auth.email_send_failed', $first->json('code') ?? $first->json('error.code') ?? $first->json('data.code'));
        $this->assertSame($first->getStatusCode(), $existing->getStatusCode(), 'an outage does not tell which emails have an account');
        $this->assertSame($first->json(), $existing->json());
    }

    public function test_forgot_when_the_send_fails_answers_a_clear_503(): void
    {
        $this->store(self::REFUSING);
        User::forceCreate(['name' => 'E', 'uid' => 'otp-' . bin2hex(random_bytes(4)), 'email' => 'has.account.otp@example.test', 'password' => 'Correct-Horse-1', 'status' => 1]);

        $this->withHeaders(['X-Device-Token' => 'qa-otp-gate'])->postJson('/api/auth/email/forgot', ['email' => 'has.account.otp@example.test'])->assertStatus(503);
    }

    public function test_forgot_with_the_log_driver_is_not_offered(): void
    {
        $this->store(['mail_driver' => 'log', 'mail_from_address' => 'no-reply@example.test']);

        $this->withHeaders(['X-Device-Token' => 'qa-otp-gate'])->postJson('/api/auth/email/forgot', ['email' => 'anyone.otp@example.test'])->assertStatus(503);
        $this->assertFalse(app(EmailPasswordLogin::class)->clientConfig()['emailRecoveryEnabled'], 'the app is not told the recovery works');
    }

    public function test_the_app_is_told_the_recovery_works_over_a_deliverable_server(): void
    {
        $this->store(self::GOOD);

        $this->assertTrue(app(EmailPasswordLogin::class)->clientConfig()['emailRecoveryEnabled']);
    }
}
