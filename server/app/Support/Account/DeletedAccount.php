<?php

declare(strict_types=1);

namespace App\Support\Account;

use App\Models\User;
use App\Services\SettingsService;
use Carbon\CarbonInterface;

/**
 * How long a deleted account can come back, in ONE place: the sign-in that answers "this account was deleted" with the date it can
 * still be restored until, the restore-account endpoint, the panel's page of deleted accounts, and the command that removes the
 * accounts whose time is over for good. The number of days is a setting of the panel (account_restore_days).
 */
final class DeletedAccount
{
    public const SETTING = 'account_restore_days';

    public const DEFAULT_DAYS = 60;

    public const MIN_DAYS = 1;

    public const MAX_DAYS = 3650;

    public static function days(): int
    {
        $value = SettingsService::getSettingValue(self::SETTING);
        if (! is_numeric($value)) {
            return self::DEFAULT_DAYS;
        }

        return max(self::MIN_DAYS, min(self::MAX_DAYS, (int) $value));
    }

    /** the last moment the account can be restored (null when it is not deleted) */
    public static function restoreUntil(User $user): ?CarbonInterface
    {
        return $user->deleted_at === null ? null : $user->deleted_at->copy()->addDays(self::days());
    }

    /** a deleted account whose time has not passed */
    public static function isRestorable(User $user): bool
    {
        $until = self::restoreUntil($user);

        return $until !== null && $until->isFuture();
    }

    /** deleted accounts whose time is over: the ones to remove for good */
    public static function expired(): \Illuminate\Database\Eloquent\Builder
    {
        return User::onlyTrashed()->where('deleted_at', '<=', now()->subDays(self::days()));
    }
}
