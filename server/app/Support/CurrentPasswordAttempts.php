<?php

namespace App\Support;

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The "current password" a panel settings form asks for (so that a stolen session cannot change the password) is a password
 * check an attacker holding a session can guess at. Wrong values are counted per (account + session): 5 in 15 minutes lock THAT
 * session's form, the right password included, until the window passes - so someone holding a stolen session locks only himself,
 * never the owner's own session. The account as a whole has a higher ceiling (25 wrong values from all its sessions together),
 * the barrier against guessing from many sessions. A right password clears the session's count.
 *
 * Each wrong value is counted with one atomic increment BEFORE it is judged, so parallel guesses cannot all slip under a limit.
 */
final class CurrentPasswordAttempts
{
    private const PER_SESSION = 5;
    private const PER_ACCOUNT = 25;
    private const WINDOW_SECONDS = 900;

    /** @return null when the value is the account's password; otherwise the reason, ready to show: a message string */
    public static function refusal(int|string $accountId, string $sessionId, mixed $given, string $currentHash, string $wrongMessage): ?string
    {
        $sessionKey = 'settings-current-password|' . $accountId . '|' . $sessionId;
        $accountKey = 'settings-current-password-account|' . $accountId;

        foreach ([$sessionKey => self::PER_SESSION, $accountKey => self::PER_ACCOUNT] as $key => $max) {
            if (RateLimiter::attempts($key) >= $max) {
                return self::locked($key);
            }
        }

        if (is_string($given) && $given !== '' && Hash::check($given, $currentHash)) {
            RateLimiter::clear($sessionKey);

            return null;
        }

        // wrong, missing or not a string: counted against both before the answer is given
        $overSession = RateLimiter::hit($sessionKey, self::WINDOW_SECONDS) > self::PER_SESSION;
        $overAccount = RateLimiter::hit($accountKey, self::WINDOW_SECONDS) > self::PER_ACCOUNT;

        return $overSession ? self::locked($sessionKey) : ($overAccount ? self::locked($accountKey) : $wrongMessage);
    }

    private static function locked(string $key): string
    {
        $seconds = RateLimiter::availableIn($key);

        return trans('auth.throttle', ['seconds' => $seconds, 'minutes' => (int) ceil($seconds / 60)]);
    }
}
