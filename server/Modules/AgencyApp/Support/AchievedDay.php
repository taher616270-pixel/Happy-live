<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Support;

/**
 * An achieved day of a host (owner 11-16): a day on which he was on a mic, in any voice room - his own or another's, in one sitting or
 * several - for at least the hours the admin set (setting `hours_days`, "the hours on the mic in the voice rooms that count a day"). The
 * hours come from the rooms' mic log through the MicHours port, the same source as the hours of the target; a day is a calendar day of
 * the application's time zone (the rooms book a mic sitting on the day it started).
 */
final class AchievedDay
{
    public const SETTING_KEY = 'hours_days';

    /** the most hours a day may ask for */
    public const MAX_HOURS = 12;

    /** what an unset setting has always meant */
    public const DEFAULT_HOURS = 2.0;

    /** the hours on the mic that make a day, as set (a stored value outside 0 < h <= 12 reads as the default) */
    public static function hours(): float
    {
        $value = \App\Services\SettingsService::getSettingValue(self::SETTING_KEY);

        return self::valid($value) ? (float) $value : self::DEFAULT_HOURS;
    }

    /** a number of hours the setting may hold: more than zero, at most MAX_HOURS */
    public static function valid(mixed $value): bool
    {
        return is_numeric($value) && (float) $value > 0 && (float) $value <= self::MAX_HOURS;
    }

    /**
     * The achieved days of the user between two instants: the days whose mic hours, summed, reach hours().
     *
     * @param  list<array{hours: float, date: string}>  $dailyHours  the rooms' answer (MicHours::dailyHours)
     */
    public static function countIn(array $dailyHours, ?float $hours = null): int
    {
        $needed = $hours ?? self::hours();

        return count(array_filter($dailyHours, fn (array $day): bool => round((float) ($day['hours'] ?? 0), 4) >= $needed));
    }
}
