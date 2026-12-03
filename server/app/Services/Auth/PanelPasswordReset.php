<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Http\Middleware\AuthenticateWeb;
use App\Mail\PanelPasswordResetMail;
use App\Services\Mail\RuntimeMailer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Password recovery of a panel account (/admin and every panel the features register) by e-mail: a one-time link with a short life.
 *
 *  - It is offered only when the mail server really delivers (RuntimeMailer::deliverable()); nothing else says whether it is.
 *  - request() answers nothing about the address: an unknown e-mail, an account of another panel, a limit reached and a failing
 *    mail server all end the same way for the caller (the failure is only logged).
 *  - The link carries 256 random bits; only an HMAC of it is stored (EmailCodes), it works once and for LINK_MINUTES.
 *  - The account is bound at request time to the panel the form belonged to (its account types come from the panel's own
 *    registration, never from the request); at the write the row, the e-mail and the type are checked again.
 *  - A new password ends every other session and the remember-me token of the account.
 */
class PanelPasswordReset
{
    public const PURPOSE = 'panel_reset';

    public const LINK_MINUTES = 20;

    public const SENDS_PER_HOUR_PER_EMAIL = 5;

    public const SENDS_PER_HOUR_PER_ADDRESS = 15;

    public function __construct(private readonly EmailCodes $codes, private readonly RuntimeMailer $mailer)
    {
    }

    public static function available(): bool
    {
        return app(RuntimeMailer::class)->deliverable();
    }

    /** The panel keys a reset can be asked for: every panel the platform knows (its own and the registered ones). */
    public static function accountTypesOf(string $portal): ?array
    {
        $row = AuthenticateWeb::portal($portal);

        return $row === null ? null : array_values($row['types']);
    }

    /** The panel's login path, always inside this site ('/admin/login', '/country/login'). */
    public static function loginPathOf(string $portal): string
    {
        $login = (string) (AuthenticateWeb::portal($portal)['login'] ?? 'admin/login');

        return '/' . ltrim($login, '/');
    }

    /** Sends the link when there is an account of this panel behind $email; returns nothing the caller could tell apart. */
    public function request(string $email, string $portal, string $ip): void
    {
        $types = self::accountTypesOf($portal);
        $email = EmailCodes::normalize($email);
        if ($types === null || $email === '' || ! $this->mailer->deliverable()) {
            return;
        }

        if ($this->overLimit($email, $ip)) {
            return;
        }

        $account = DB::table('admin_users')->where('email', $email)->whereIn('type', $types)->whereNull('deleted_at')->first(['id']);
        if ($account === null) {
            return;
        }

        try {
            $token = $this->codes->issueLink($email, self::PURPOSE, ['admin_id' => (int) $account->id, 'portal' => $portal], self::LINK_MINUTES);
        } catch (\Throwable $e) {
            \Log::error('panel password reset link not issued', \App\Support\FailureForLog::of($e));

            return;
        }

        // sent after the answer has gone: a slow mail server must not tell a known address from an unknown one by the time it takes
        // the host of the link is the site's own (APP_URL), never the Host header of the request: a forged header would put an
        // attacker's address in the owner's mail
        $link = rtrim((string) config('app.url'), '/') . '/' . trim((string) config('admin.route.prefix'), '/') . '/password/reset/';
        \App\Jobs\SendPanelPasswordResetMailJob::dispatch($email, $link . $token, self::LINK_MINUTES, app()->getLocale());
    }

    /** Is this link still good (nothing is spent)? The panel it was issued for, or null. */
    public function portalOf(string $token): ?string
    {
        $row = $this->codes->peekLink(self::PURPOSE, $token);

        return $row === null ? null : (string) ($row['payload']['portal'] ?? '');
    }

    /**
     * Spends the link and writes the new password, in one transaction: a failed write gives the link back. Returns the panel's login
     * path, or null when the link is wrong, expired, spent, or its account is no longer the one it was issued for.
     */
    public function reset(string $token, string $password): ?string
    {
        $row = $this->codes->peekLink(self::PURPOSE, $token);
        if ($row === null) {
            return null;
        }

        $portal = (string) ($row['payload']['portal'] ?? '');
        $types = self::accountTypesOf($portal);
        if ($types === null) {
            return null;
        }

        $adminId = (int) ($row['payload']['admin_id'] ?? 0);

        try {
            $done = DB::transaction(function () use ($row, $types, $password, $adminId): bool {
                if (! $this->codes->consume($row['id'])) {
                    return false;   // the other of two parallel submissions
                }

                $changed = DB::table('admin_users')
                    ->where('id', $adminId)
                    ->where('email', $row['email'])
                    ->whereIn('type', $types)
                    ->whereNull('deleted_at')
                    ->update(['password' => Hash::make($password), 'remember_token' => null, 'updated_at' => now()]);

                if ($changed !== 1) {
                    throw new \RuntimeException('account changed');
                }

                DB::table('sessions')->where('user_id', $adminId)->delete();

                return true;
            });
        } catch (\RuntimeException) {
            return null;
        }

        return $done ? self::loginPathOf($portal) : null;
    }

    private function overLimit(string $email, string $ip): bool
    {
        $emailKey = 'panel-reset-email|' . sha1($email);
        $ipKey = 'panel-reset-ip|' . sha1($ip);
        if (RateLimiter::tooManyAttempts($emailKey, self::SENDS_PER_HOUR_PER_EMAIL) || RateLimiter::tooManyAttempts($ipKey, self::SENDS_PER_HOUR_PER_ADDRESS)) {
            return true;
        }
        RateLimiter::hit($emailKey, 3600);
        RateLimiter::hit($ipKey, 3600);

        return false;
    }
}
