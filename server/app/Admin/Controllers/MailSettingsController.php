<?php

declare(strict_types=1);

namespace App\Admin\Controllers;

use App\Exceptions\CValidationException;
use App\Http\Controllers\Api\V1\EmailAuthController;
use App\Mail\MailSettingsTestMail;
use App\Services\Mail\AccountMailSettings;
use App\Services\Mail\RuntimeMailer;
use App\Services\SettingsService;
use App\Support\FailureForLog;
use Encore\Admin\Facades\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Third Party > Email Settings: the whole mail server of the account emails (driver, host, port, encryption, username,
 * password, from address and name), the OTP confirmation of a new email account, and a test email. Whoever rewrites the mail server decides
 * where every sign-up and reset code goes, so only the platform administrator reaches this (not every holder of edit-settings), and the
 * server is written by its one writer, AccountMailSettings (validated, the password encrypted). The password box is never filled: empty
 * keeps the stored one.
 */
class MailSettingsController extends MainController
{
    public $permission_name = 'settings';

    public function save(Request $request, AccountMailSettings $mail, RuntimeMailer $mailer)
    {
        $this->authorizePlatformAdmin();

        $in = ['driver' => (string) ($request->input('mail_driver') ?: 'smtp'), 'username' => (string) ($request->input('smtp_username') ?? '')];
        foreach (['smtp_host' => 'host', 'smtp_port' => 'port', 'smtp_encryption' => 'encryption', 'mail_from_address' => 'from_address', 'mail_from_name' => 'from_name', 'smtp_password' => 'password'] as $field => $key) {
            if (trim((string) $request->input($field, '')) !== '') {   // a blank box keeps what is stored (the password above all)
                $in[$key] = trim((string) $request->input($field));
            }
        }

        try {
            $mail->validate($in);
        } catch (CValidationException $e) {
            admin_toastr($e->getMessage(), 'error');

            return back()->withInput($request->except('smtp_password'));
        }

        // The OTP confirmation is only ever ON over a mail server that really delivered a test email to the administrator, with the
        // settings about to be saved. That holds for turning it on AND for changing the server while it is on: a server that does not
        // deliver is not saved at all (the one that works stays), so a sign-up code can never be sent into a void.
        $wantsOtp = $request->has('email_register_verification') ? $request->boolean('email_register_verification') : EmailAuthController::verificationRequired();
        if ($wantsOtp) {
            $refusal = $this->deliveryRefusal($mailer->with($mail->candidate($in)), (string) (Admin::user()->email ?? ''));
            if ($refusal !== null) {
                admin_toastr($refusal, 'error');

                return back()->withInput($request->except('smtp_password'));
            }
        }

        $mail->save($in);

        if ($request->has('email_register_verification')) {
            (new SettingsService())->set('email_register_verification', $request->boolean('email_register_verification') ? '1' : '0');
        }

        admin_toastr(__('Settings updated successfully!'), 'success');

        return back();
    }

    public function test(Request $request, RuntimeMailer $mailer)
    {
        $this->authorizePlatformAdmin();

        $to = trim((string) $request->input('test_to', ''));
        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            admin_toastr(__('Enter the address the test email goes to'), 'error');

            return back();
        }
        if (! $mailer->configured()) {
            admin_toastr(__('The mail server is not set up yet: fill in the host and the from address, then Save.'), 'error');

            return back();
        }
        if (! $mailer->deliverable()) {
            admin_toastr(__('The log-only driver sends nothing, so a test email cannot reach a mailbox. Choose SMTP and Save.'), 'error');

            return back();
        }

        try {
            $mailer->send($to, new MailSettingsTestMail());
        } catch (\Throwable $e) {
            // the SMTP dialogue can carry the server's banner and the account name: the detail goes to the log, not to the page
            Log::error('mail settings: the test email failed', FailureForLog::of($e));
            admin_toastr(__('The mail server refused the test email. Check the host, the port, the encryption and the account, then try again.'), 'error');

            return back();
        }

        admin_toastr(__('The test email was sent to :to.', ['to' => $to]), 'success');

        return back();
    }

    /** why $mailer cannot be relied on to deliver a code, or null after a real test email reached $to (the log driver delivers nothing) */
    private function deliveryRefusal(RuntimeMailer $mailer, string $to): ?string
    {
        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            return __('The OTP confirmation is tested by sending a real email to your own account: add a valid email to your account first.');
        }
        if ($mailer->driver() === 'log') {
            return __('The OTP confirmation needs a mail server that really sends: the log-only driver sends nothing. Nothing was saved.');
        }
        if (! $mailer->configured()) {
            return __('The OTP confirmation needs the mail server set up: fill in the host and the from address. Nothing was saved.');
        }

        try {
            $mailer->send($to, new MailSettingsTestMail());
        } catch (\Throwable $e) {
            Log::error('mail settings: the test email before the OTP confirmation failed', FailureForLog::of($e));

            return __('The test email to :to could not be sent with these settings, so the OTP confirmation stays off and nothing was saved. Check the host, the port, the encryption and the account, then try again.', ['to' => $to]);
        }

        return null;
    }

    private function authorizePlatformAdmin(): void
    {
        if (! Admin::user()->isAdministrator()) {
            abort(403);
        }
    }
}
