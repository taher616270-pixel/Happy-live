<?php

namespace App\Support;

use App\Http\Middleware\ThrottleFailedPortalLogins;
use App\Models\Code;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Support's way back for a panel account that was denied recovery (by a stranger, or by its own mistakes): clears what the
 * recovery limits hold against ONE account, so the owner can ask for a code again at once instead of waiting for the windows to pass.
 *
 * Limits keyed by an address (the per-address guesses, sends and request buckets) can only be cleared for the addresses given:
 * a limiter key cannot be listed, so pass the owner's address (and a stranger's, if known); without an address those expire alone
 * (the request buckets in a minute, the daily send caps in 24 hours). Nothing here touches the password or the session.
 */
final class RecoveryAllowance
{
    private const ENDPOINTS = ['send-recovery-code', 'verify-recovery-code'];

    /**
     * @param  list<string>  $addresses
     * @return int the number of limiter keys cleared
     */
    public static function reset(int $accountId, string $email, array $addresses = []): int
    {
        $cleared = 0;
        $forget = function (string $key) use (&$cleared): void {
            RateLimiter::clear($key);
            $cleared++;
        };

        $forget("otp-send-account|{$accountId}");
        $forget('settings-current-password-account|' . $accountId);

        $name = ThrottleFailedPortalLogins::emailKey($email);
        foreach (self::ENDPOINTS as $endpoint) {
            $forget("portal-recovery-user|{$endpoint}|{$name}");
        }

        foreach ($addresses as $address) {
            $forget("otp-send-wait|{$accountId}|{$address}");
            $forget("otp-send-day|{$accountId}|{$address}");
            foreach (self::ENDPOINTS as $endpoint) {
                $forget("portal-recovery-ip|{$endpoint}|{$address}");
                foreach (\App\Http\Middleware\AuthenticateWeb::tenantSegments() as $portal) {
                    $forget("portal-recovery|{$address}|{$portal}/{$endpoint}|{$name}");
                }
            }
        }

        // the guesses spent on a code are bound to that code, so the open codes are closed (the owner asks for a new one, with fresh
        // guesses) rather than cleared
        Code::where('aid', (string) $accountId)->where('used', false)->update(['used' => true]);

        return $cleared;
    }
}
