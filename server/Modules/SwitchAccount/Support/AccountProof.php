<?php

namespace Modules\SwitchAccount\Support;

use App\Helpers\Common;
use App\Models\User;
use App\Support\DeviceSessionTokens;
use Laravel\Sanctum\Sanctum;

/**
 * What proves "I own this account" to add-account and switch-account: the account's own LIVE DEVICE SESSION token, and nothing else.
 *
 *  - a service token (a game's, a webview's: ability 'service') is not a session, so it proves nothing;
 *  - a token the account has since replaced by signing in again is not live: with the single-device rule on, only the newest
 *    session token is (the same rule CheckLatestToken applies to every request), so a stolen or leaked old token cannot add or
 *    switch into the account;
 *  - a session token older than MAX_AGE_DAYS proves nothing.
 */
final class AccountProof
{
    public const MAX_AGE_DAYS = 14;

    /** the account this token is the live session of, or null when it proves nothing */
    public function owner(string $plainToken): ?User
    {
        $token = $this->find($plainToken);
        if ($token === null) {
            return null;
        }
        $user = $token->tokenable;

        return $user instanceof User && $this->isLiveSession($user, $token) ? $user : null;
    }

    /** whether $plainToken is $user's own live session token */
    public function proves(User $user, string $plainToken): bool
    {
        $token = $this->find($plainToken);

        return $token !== null
            && $token->tokenable_type === (new User())->getMorphClass()
            && (int) $token->tokenable_id === (int) $user->id
            && $this->isLiveSession($user, $token);
    }

    private function find(string $plainToken): ?object
    {
        $plainToken = trim($plainToken);
        if ($plainToken === '') {
            return null;
        }
        $model = Sanctum::$personalAccessTokenModel;
        $token = $model::findToken($plainToken);

        return $token !== null && $token->tokenable_type === (new User())->getMorphClass() ? $token : null;
    }

    private function isLiveSession(User $user, object $token): bool
    {
        if (! DeviceSessionTokens::isSession($token)) {
            return false;
        }
        if ($token->created_at === null || $token->created_at < now()->subDays(self::MAX_AGE_DAYS)) {
            return false;
        }
        // a token the framework itself calls expired proves nothing (it would be refused on every ordinary request)
        if ($token->expires_at !== null && $token->expires_at->isPast()) {
            return false;
        }
        $latest = DeviceSessionTokens::only($user->tokens())->max('id');

        return $latest !== null && (int) $token->getKey() === (int) $latest;
    }
}
