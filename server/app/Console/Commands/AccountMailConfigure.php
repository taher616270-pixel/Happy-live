<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Mail\AccountMailSettings;
use Illuminate\Console\Command;
use App\Exceptions\CValidationException;

/**
 * Sets the SMTP server the account emails (sign-up and reset codes) go through. The only way to write those settings: they are
 * protected from the panel's generic settings savers, because whoever can rewrite them decides where every reset code goes.
 * The password is read from the ACCOUNT_MAIL_PASSWORD environment variable or a hidden prompt, never from the command line.
 */
class AccountMailConfigure extends Command
{
    protected $signature = 'account-mail:configure {--show : print the current settings (the password only as set / not set)}
        {--host=} {--port=} {--username=} {--encryption= : tls, ssl or none} {--from= : the from address} {--from-name=} {--ask-password}';

    protected $description = 'Set the SMTP server of the account emails (sign-up and password-reset codes)';

    public function handle(AccountMailSettings $settings): int
    {
        if ($this->option('show')) {
            foreach ($settings->show() as $key => $value) {
                $this->line(sprintf('%-20s %s', $key, $value));
            }

            return self::SUCCESS;
        }

        $in = [];
        foreach (['host' => 'host', 'port' => 'port', 'username' => 'username', 'encryption' => 'encryption', 'from' => 'from_address', 'from-name' => 'from_name'] as $option => $field) {
            if ($this->option($option) !== null) {
                $in[$field] = $this->option($option);
            }
        }
        $fromEnv = getenv('ACCOUNT_MAIL_PASSWORD');
        if ($this->option('ask-password')) {
            $in['password'] = (string) $this->secret('SMTP password');
        } elseif ($fromEnv !== false) {
            $in['password'] = $fromEnv;
        }

        if ($in === []) {
            $this->error('Nothing to set. Use --host, --port, --username, --encryption, --from, --from-name, --ask-password (or ACCOUNT_MAIL_PASSWORD), or --show.');

            return self::INVALID;
        }

        try {
            $settings->save($in);
        } catch (CValidationException $e) {
            $this->error($e->getMessage());

            return self::INVALID;
        }

        $this->info('Saved: ' . implode(', ', array_keys($in)));

        return self::SUCCESS;
    }
}
