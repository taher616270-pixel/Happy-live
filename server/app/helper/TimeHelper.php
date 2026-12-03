<?php

namespace App\helper;

use App\Support\FixedWeek;

/**
 * The business week is Sunday to Saturday on every server (#1314): no setting, no cache. The old rows of the two retired week settings are read by
 * App\Support\LegacyWeekSetting for the freeze scripts only.
 */
class TimeHelper
{
    public static function weekStart(): string
    {
        return 'SUNDAY';
    }

    public static function weekEnd(): string
    {
        return 'SATURDAY';
    }

    public static function startOfWeekConst(): int
    {
        return FixedWeek::SUNDAY;
    }

    public static function endOfWeekConst(): int
    {
        return \Carbon\Carbon::SATURDAY;
    }
}
