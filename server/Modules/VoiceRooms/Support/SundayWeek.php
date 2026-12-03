<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Support;

use Carbon\CarbonInterface;

/**
 * The week of the rooms' figures (owner decision 11-26: the week always runs Sunday to Saturday). Its bucket key is `YYYY-Www` of the Sunday that opens the week, counted
 * the way MySQL's YEARWEEK(x, 0) counts it (the first Sunday of the year opens week 1; the days before it are the last week of the year before), so the SQL that groups
 * by YEARWEEK(x, 0) and the labels the PHP draws are the same string.
 */
final class SundayWeek
{
    /** The key of the week that holds [$day]: the year and the number of the week of its Sunday. */
    public static function key(CarbonInterface $day): string
    {
        $sunday = $day->copy()->startOfWeek(CarbonInterface::SUNDAY);

        return sprintf('%d-W%02d', $sunday->year, intdiv($sunday->dayOfYear - 1, 7) + 1);
    }

    /** The key of a `YEARWEEK(x, 0)` value (year * 100 + week). */
    public static function keyOfYearWeek(int|string $yearWeek): string
    {
        $yearWeek = (int) $yearWeek;

        return sprintf('%d-W%02d', intdiv($yearWeek, 100), $yearWeek % 100);
    }
}
