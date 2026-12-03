<?php

declare(strict_types=1);

namespace App\Services\Mail;

use App\Services\SettingsService;
use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;

/**
 * Sends the account emails (sign-up code, password reset) through the mail server the panel's settings name (mail_driver: smtp | log;
 * smtp_host, smtp_port, smtp_username, smtp_password_enc [encrypted], smtp_encryption, mail_from_address, mail_from_name), falling back to
 * the deploy's own MAIL_* environment. Nothing is configured until someone fills one of the two in: configured() says so, and the sign-up /
 * reset routes answer "email not configured" instead of failing silently. The log driver sends nothing: the message goes to the server log
 * (a test install).
 */
class RuntimeMailer
{
    public const DRIVERS = ['smtp', 'log'];

    private const MAILER = 'account_smtp';

    private const DEFAULT_HOST = 'smtp.mailgun.org';   // config/mail.php's stock host: no deploy chose it

    /** @var array<string,string> settings that win over the stored ones: a candidate server tried out before it is saved (with()) */
    private array $override = [];

    /** a copy of this mailer that reads $settings (setting key => value) instead of the stored ones, so a server can be tried before it is saved */
    public function with(array $settings): static
    {
        $copy = clone $this;
        $copy->override = $settings;

        return $copy;
    }

    /**
     * Whether a code can really reach a mailbox: the server is set up AND is not the log driver (which writes the message to the
     * server log and sends nothing). The sign-up OTP and the reset codes depend on this, not on configured().
     */
    public function deliverable(): bool
    {
        return $this->configured() && $this->driver() !== 'log';
    }

    public function configured(): bool
    {
        return ($this->driver() === 'log' || $this->host() !== '') && filter_var($this->fromAddress(), FILTER_VALIDATE_EMAIL) !== false;
    }

    public function driver(): string
    {
        $driver = (string) $this->setting('mail_driver');

        return in_array($driver, self::DRIVERS, true) ? $driver : 'smtp';
    }

    public function send(string $to, Mailable $mail): void
    {
        config(['mail.mailers.' . self::MAILER => $this->driver() === 'log' ? ['transport' => 'log'] : [
            'transport' => 'smtp',
            'host' => $this->host(),
            'port' => (int) ($this->setting('smtp_port') ?: config('mail.mailers.smtp.port', 587)),
            'encryption' => $this->encryption(),
            'username' => $this->setting('smtp_username') ?: config('mail.mailers.smtp.username'),
            'password' => $this->password(),
            'timeout' => 15,
        ]]);
        Mail::purge(self::MAILER);

        Mail::mailer(self::MAILER)->to($to)->send($mail->from($this->fromAddress(), $this->fromName()));
    }

    private function encryption(): ?string
    {
        $value = $this->setting('smtp_encryption') ?: config('mail.mailers.smtp.encryption', 'tls');

        return $value === 'none' || $value === '' ? null : $value;
    }

    private function host(): string
    {
        $host = trim((string) $this->setting('smtp_host'));
        if ($host !== '') {
            return $host;
        }
        $env = trim((string) config('mail.mailers.smtp.host'));

        return $env === self::DEFAULT_HOST ? '' : $env;
    }

    private function fromAddress(): string
    {
        return trim((string) ($this->setting('mail_from_address') ?: config('mail.from.address')));
    }

    private function fromName(): string
    {
        return trim((string) ($this->setting('mail_from_name') ?: config('mail.from.name') ?: config('app.name')));
    }

    private function password(): ?string
    {
        $encrypted = (string) $this->setting('smtp_password_enc');
        if ($encrypted !== '') {
            try {
                return Crypt::decryptString($encrypted);
            } catch (\Throwable) {
                return null;
            }
        }

        return config('mail.mailers.smtp.password');
    }

    private function setting(string $key): ?string
    {
        if (array_key_exists($key, $this->override)) {
            return (string) $this->override[$key];
        }

        $value = SettingsService::getSettingValue($key);

        return $value === null ? null : (string) $value;
    }
}
