<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * The one definition of a calendar boundary (base:boundaries@1): every day,
 * week and month a feature counts comes from here, in UTC (00:00 GMT, the
 * week Sunday..Saturday, the month from the 1st), so the ranking, the
 * agency target and the host level can never start a period on different
 * days. Written for the agencies feature, whose signed module requires
 * this component and names this class; the semantics are the ones its
 * changelog and tests describe.
 *
 * window() is the closed window [first second, last second]; range() is
 * the half-open [first second, next window's first second).
 *
 * The week that was open when the fixed Sunday week shipped on a server
 * whose old week started on another day is kept by the `week_cutover`
 * setting (written once by the upgrade): the old week ends on its own old
 * edge, the days between that edge and the next Sunday are in the first
 * new week, which ends on the first Saturday that makes it 7 days or
 * more, and the week before the old one keeps its real 7 days. No day is
 * in two windows and none is lost.
 */
final class Boundaries
{
    public const DAY = 'day';
    public const WEEK = 'week';
    public const MONTH = 'month';
    public const FIFTEEN_DAYS = 'fifteen_days';
    public const FIFTEEN = self::FIFTEEN_DAYS;

    public const WEEKDAYS = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];

    public const CUTOVER_KEY = 'week_cutover';

    /** @var array{old_start:string,old_end:string,first_start:string,first_end:string}|null|false false = not read yet */
    private static array|null|false $cutover = false;

    /** forget the cutover read so far (the setting was just written, or a test wrote one) */
    public static function flush(): void
    {
        self::$cutover = false;
    }

    /** the UTC calendar date (Y-m-d) of $at (now by default) */
    public static function today(CarbonInterface|string|null $at = null): string
    {
        return self::moment($at)->toDateString();
    }

    /** 00:00:00 UTC of the calendar date $date names */
    public static function startOfDate(CarbonInterface|string $date): Carbon
    {
        if ($date instanceof CarbonInterface) {
            return Carbon::parse($date->copy()->setTimezone('UTC')->toDateString(), 'UTC');
        }

        return Carbon::parse(substr(trim($date), 0, 10), 'UTC');
    }

    /**
     * [start, end] of the window of $type containing $at, both inclusive
     * (end is its last second).
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function window(string $type, CarbonInterface|string|null $at = null): array
    {
        [$start, $next] = self::range($type, $at);

        return [$start, $next->copy()->subSecond()];
    }

    /**
     * [start, next start) of the window of $type containing $at.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function range(string $type, CarbonInterface|string|null $at = null): array
    {
        $moment = self::moment($at);
        $day = $moment->copy()->startOfDay();

        switch ($type) {
            case self::WEEK:
            case 'weekly':
                [$start, $end] = self::weekDays($day);

                return [$start, $end->copy()->addDay()];
            case self::MONTH:
            case 'monthly':
                $start = $day->copy()->startOfMonth();

                return [$start, $start->copy()->addMonth()];
            case self::FIFTEEN_DAYS:
                if ($day->day <= 15) {
                    $start = $day->copy()->startOfMonth();

                    return [$start, $start->copy()->addDays(15)];
                }
                $start = $day->copy()->startOfMonth()->addDays(15);

                return [$start, $day->copy()->startOfMonth()->addMonth()];
            default: // day / daily
                return [$day, $day->copy()->addDay()];
        }
    }

    /**
     * The cutover plan for a server whose open old week is
     * $oldStart..$oldEnd (dates): the old week kept, then the first new
     * week from the day after it to the first Saturday that makes it
     * 7 days or more.
     *
     * @return array{old_start:string,old_end:string,first_start:string,first_end:string}
     */
    public static function cutoverFrom(CarbonInterface $oldStart, CarbonInterface $oldEnd): array
    {
        $start = self::startOfDate($oldStart);
        $end = self::startOfDate($oldEnd);
        $firstStart = $end->copy()->addDay();
        $firstEnd = $firstStart->copy()->addDays(6);
        while ($firstEnd->dayOfWeek !== Carbon::SATURDAY) {
            $firstEnd->addDay();
        }

        return [
            'old_start' => $start->toDateString(),
            'old_end' => $end->toDateString(),
            'first_start' => $firstStart->toDateString(),
            'first_end' => $firstEnd->toDateString(),
        ];
    }

    /**
     * The cutover plan for a server whose old week starts on
     * $oldWeekStart (a Carbon day-of-week constant), planned at $at: the
     * old week open at $at is kept whole.
     *
     * @return array{old_start:string,old_end:string,first_start:string,first_end:string}
     */
    public static function planCutover(CarbonInterface $at, int $oldWeekStart): array
    {
        $day = self::startOfDate($at);
        $back = ($day->dayOfWeek - $oldWeekStart + 7) % 7;
        $oldStart = $day->copy()->subDays($back);

        return self::cutoverFrom($oldStart, $oldStart->copy()->addDays(6));
    }

    /** @return array{0: Carbon, 1: Carbon} first and last DAY of the week containing $day, at 00:00 UTC */
    private static function weekDays(Carbon $day): array
    {
        $plan = self::cutover();
        if ($plan !== null) {
            $oldStart = self::startOfDate($plan['old_start']);
            $oldEnd = self::startOfDate($plan['old_end']);
            $firstStart = self::startOfDate($plan['first_start']);
            $firstEnd = self::startOfDate($plan['first_end']);
            if ($day->betweenIncluded($oldStart, $oldEnd)) {
                return [$oldStart, $oldEnd];
            }
            if ($day->betweenIncluded($firstStart, $firstEnd)) {
                return [$firstStart, $firstEnd];
            }
            if ($day->lt($oldStart)) {
                // the week before the old one keeps its real 7 days on the
                // old schedule; earlier Sunday weeks stop where it starts
                $beforeStart = $oldStart->copy()->subDays(7);
                if ($day->gte($beforeStart)) {
                    return [$beforeStart, $oldStart->copy()->subDay()];
                }
                [$start, $end] = self::sundayWeek($day);
                if ($end->gte($beforeStart)) {
                    $end = $beforeStart->copy()->subDay();
                }

                return [$start, $end];
            }
        }

        return self::sundayWeek($day);
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private static function sundayWeek(Carbon $day): array
    {
        $start = $day->copy()->subDays($day->dayOfWeek);

        return [$start, $start->copy()->addDays(6)];
    }

    /** @return array{old_start:string,old_end:string,first_start:string,first_end:string}|null */
    private static function cutover(): ?array
    {
        if (self::$cutover !== false) {
            return self::$cutover;
        }
        try {
            $value = DB::table('settings')->where('key', self::CUTOVER_KEY)->value('value');
            $plan = is_string($value) ? json_decode($value, true) : null;
            self::$cutover = is_array($plan)
                && isset($plan['old_start'], $plan['old_end'], $plan['first_start'], $plan['first_end'])
                ? $plan
                : null;
        } catch (\Throwable) {
            // no database or no settings table yet: the Sunday week alone
            self::$cutover = null;
        }

        return self::$cutover;
    }

    private static function moment(CarbonInterface|string|null $at): Carbon
    {
        if ($at === null) {
            return Carbon::now('UTC');
        }
        if ($at instanceof CarbonInterface) {
            return Carbon::instance($at)->setTimezone('UTC');
        }

        return Carbon::parse($at, 'UTC');
    }
}
