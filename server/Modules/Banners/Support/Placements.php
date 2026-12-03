<?php

namespace Modules\Banners\Support;

use App\Support\StripPlaces;
use Carbon\Carbon;

/** The places a banner shows in (the announced list pages) and the duration units, in one place: the panel grid, the form, the switch and the entities all read it. */
final class Placements
{
    /** the `form` select of a banner => the unit its duration is counted in */
    public const UNITS = [1 => 'hours', 2 => 'days', 3 => 'months', 4 => 'lifetime'];

    /** the ceiling of any end date: past it the column overflows */
    public const MAX_YEARS = 12;

    /** @return list<string> the places a banner can show in: the list pages the installed features announced (StripPlaces) */
    public static function ids(): array
    {
        return StripPlaces::ids();
    }

    /** @return array<string, string> placement => its panel label */
    public static function labels(): array
    {
        return StripPlaces::labels();
    }

    public static function unitOf(int|string|null $form): string
    {
        return self::UNITS[(int) $form] ?? 'hours';
    }

    /** when a placement counted from $from ends; null for a lifetime one. A unit nobody knows counts hours. */
    public static function endAt(string $unit, int $count, ?Carbon $from = null): ?Carbon
    {
        if ($unit === 'lifetime') {
            return null;
        }

        $end = ($from ?? Carbon::now())->copy();
        match ($unit) {
            'days' => $end->addDays($count),
            'months' => $end->addMonths($count),
            default => $end->addHours($count),
        };

        return $end;
    }

    public static function ceiling(Carbon $end): Carbon
    {
        $max = Carbon::now()->addYears(self::MAX_YEARS);

        return $end->greaterThan($max) ? $max : $end;
    }
}
