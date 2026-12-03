<?php

declare(strict_types=1);

namespace App\Services\Mail;

use App\Helpers\Common;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;
use App\Exceptions\CValidationException;

/**
 * The ONE writer of the mail server the account emails go through (sign-up and password-reset codes). The keys are protected
 * (SensitiveKeyGuard::protectedKeys()): the generic settings savers cannot touch them, because whoever rewrites them chooses where
 * every reset code is delivered. This writer validates and stores the password encrypted; it is reached from the
 * account-mail:configure command (a shell on the server) and from Third Party > Email Settings (MailSettingsController, the
 * platform administrator only - item 6).
 */
final class AccountMailSettings
{
    public const KEYS = ['mail_driver', 'smtp_host', 'smtp_port', 'smtp_username', 'smtp_password_enc', 'smtp_encryption', 'mail_from_address', 'mail_from_name'];

    /**
     * @param  array{driver?:string,host?:string,port?:int|string,username?:string,password?:string,encryption?:string,from_address?:string,from_name?:string}  $in
     *        only the keys present are written; an empty username/password clears it
     */
    public function save(array $in): void
    {
        $this->validate($in);

        $settings = new SettingsService();

        Common::withGuardedKeyWrite(function () use ($in, $settings): void {
            // literal keys on purpose: the settings-write ratchet wants every key a writer stores spelled out
            if (array_key_exists('driver', $in)) {
                $settings->set('mail_driver', (string) ($in['driver'] ?? ''));
            }
            if (array_key_exists('host', $in)) {
                $settings->set('smtp_host', (string) ($in['host'] ?? ''));
            }
            if (array_key_exists('port', $in)) {
                $settings->set('smtp_port', (string) ($in['port'] ?? ''));
            }
            if (array_key_exists('username', $in)) {
                $settings->set('smtp_username', (string) ($in['username'] ?? ''));
            }
            if (array_key_exists('encryption', $in)) {
                $settings->set('smtp_encryption', (string) ($in['encryption'] ?? ''));
            }
            if (array_key_exists('from_address', $in)) {
                $settings->set('mail_from_address', (string) ($in['from_address'] ?? ''));
            }
            if (array_key_exists('from_name', $in)) {
                $settings->set('mail_from_name', (string) ($in['from_name'] ?? ''));
            }
            if (array_key_exists('password', $in)) {
                $password = (string) ($in['password'] ?? '');
                $settings->set('smtp_password_enc', $password === '' ? '' : Crypt::encryptString($password));
            }
        });

        foreach (self::KEYS as $key) {
            SettingsService::forgetSettingCaches($key);
        }
    }

    /**
     * The settings as they WOULD be after save($in): what is stored now with $in on top (the password encrypted), by setting key.
     * Nothing is written; RuntimeMailer::with() reads it to try the server out before it is saved.
     *
     * @return array<string,string>
     */
    public function candidate(array $in): array
    {
        $out = [];
        foreach (self::KEYS as $key) {
            $out[$key] = (string) (SettingsService::getSettingValue($key) ?? '');
        }
        foreach (['driver' => 'mail_driver', 'host' => 'smtp_host', 'port' => 'smtp_port', 'username' => 'smtp_username', 'encryption' => 'smtp_encryption', 'from_address' => 'mail_from_address', 'from_name' => 'mail_from_name'] as $field => $key) {
            if (array_key_exists($field, $in)) {
                $out[$key] = (string) ($in[$field] ?? '');
            }
        }
        if (array_key_exists('password', $in)) {
            $password = (string) ($in['password'] ?? '');
            $out['smtp_password_enc'] = $password === '' ? '' : Crypt::encryptString($password);
        }

        return $out;
    }

    /** @throws CValidationException the first thing wrong with $in (nothing is written) */
    public function validate(array $in): void
    {
        $rules = [
            'driver' => ['sometimes', 'in:' . implode(',', RuntimeMailer::DRIVERS)],
            'host' => ['sometimes', 'string', 'max:253', 'regex:/^[A-Za-z0-9]([A-Za-z0-9.\-]*[A-Za-z0-9])?$/'],
            'port' => ['sometimes', 'integer', 'between:1,65535'],
            'username' => ['sometimes', 'nullable', 'string', 'max:255', 'not_regex:/[\x00-\x1F\x7F]/'],
            'password' => ['sometimes', 'nullable', 'string', 'max:255', 'not_regex:/[\x00-\x1F\x7F]/'],
            'encryption' => ['sometimes', 'in:tls,ssl,none'],
            'from_address' => ['sometimes', 'email:rfc,strict', 'max:255', static function (string $attribute, mixed $value, \Closure $fail): void {
                if (preg_match('/[\x00-\x1F\x7F"<>,;]/', (string) $value) === 1) {
                    $fail(__('The :attribute must be a plain email address.', ['attribute' => $attribute]));
                }
            }],
            'from_name' => ['sometimes', 'nullable', 'string', 'max:100', 'not_regex:/[\x00-\x1F\x7F<>]/'],
        ];
        $v = Validator::make($in, $rules);
        if ($v->fails()) {
            throw new CValidationException($v->errors()->first());
        }
    }

    /** @return array<string,string> the settings as stored, with the password reduced to "set" / "not set" */
    public function show(): array
    {
        $out = [];
        foreach (self::KEYS as $key) {
            $value = (string) (SettingsService::getSettingValue($key) ?? '');
            $out[$key] = $key === 'smtp_password_enc' ? ($value === '' ? 'not set' : 'set') : $value;
        }

        return $out;
    }
}
