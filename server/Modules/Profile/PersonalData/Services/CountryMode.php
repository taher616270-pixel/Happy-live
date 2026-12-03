<?php

declare(strict_types=1);

namespace Modules\Profile\PersonalData\Services;

use App\Models\User;
use App\Services\SettingsService;

/**
 * How a user gets a country, one setting of the panel (`country_mode`):
 *  - `user` (default): the user picks it and may change it from the profile; a new account is not asked for it.
 *  - `auto`: the country comes from the IP at sign-up (IpCountry); when the IP names none the app asks the user to pick one before going on,
 *    and a country that is set (found or picked) can never be edited.
 */
final class CountryMode
{
    public const KEY = 'country_mode';
    public const USER = 'user';
    public const AUTO = 'auto';
    public const OPTIONAL = 'country_optional';

    public static function current(): string
    {
        return (string) (new SettingsService())->get(self::KEY, self::USER) === self::AUTO ? self::AUTO : self::USER;
    }

    public static function isAuto(): bool
    {
        return self::current() === self::AUTO;
    }

    /** the panel lets a new account go on without a country (default: the country is asked for) */
    public static function optional(): bool
    {
        return (string) (new SettingsService())->get(self::OPTIONAL, '0') === '1';
    }

    /** auto mode and the user already has a country: it cannot be edited */
    public static function lockedFor(User $user): bool
    {
        return self::isAuto() && (int) $user->country_id > 0;
    }

    /** auto mode and the user has none yet: the app makes him pick one */
    public static function requiredFor(User $user): bool
    {
        return self::isAuto() && (int) $user->country_id <= 0;
    }
}
