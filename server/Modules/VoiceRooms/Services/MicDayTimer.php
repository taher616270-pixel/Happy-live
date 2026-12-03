<?php

namespace Modules\VoiceRooms\Services;

use App\Helpers\Common;

/**
 * Closes the open mic timer of a user and marks the day done once the hours of the day reach the setting (`hours_days`, two hours when it was
 * never set). The setting is read here and nowhere else in the rooms: every count of days (this one, the port's, the salary window's) asks
 * {@see self::requiredHours()}, and no hour is ever cut to an int.
 */
class MicDayTimer
{
    public const DEFAULT_REQUIRED_HOURS = 2.0;

    /** The hours a day needs to count as achieved (the agencies' `hours_days` setting). */
    public static function requiredHours(): float
    {
        $value = Common::getSettingValue('hours_days');

        return is_numeric($value) ? (float) $value : self::DEFAULT_REQUIRED_HOURS;
    }

    public static function calcTime($uid)
    {
        // The mic hours belong to the voice rooms, which close the open timer (of whatever day it was opened, cut at midnight) and answer the
        // hours the user has done today (null when he has no open timer, and when the rooms are not installed).
        $userHours = app(\Modules\VoiceRooms\Contracts\HostingHours::class)->closeTodayTimer((int) $uid);

        if ($userHours !== null && round($userHours, 2) >= round(self::requiredHours(), 2)) {
            \App\Support\FeatureCalls::call('agency.count_hosting_day', null, (int) $uid);
        }
    }
}
