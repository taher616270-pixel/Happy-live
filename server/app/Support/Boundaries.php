<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The ONE definition of where a day, a week and a month start, for every feature that counts them (ranking, agencies' targets, host level, events, tasks...).
 *
 * Fixed by the owner, with no setting: the day starts at 00:00 GMT (UTC), the week starts on Sunday, the month on the 1st. Nothing here reads
 * `app.timezone`, the server clock zone, the locale (a Carbon locale moves the first day of the week) or a user's zone: a server whose APP_TIMEZONE is
 * set to another zone, or an Arabic locale, counts the same days. A feature never writes its own `startOfWeek()` / `startOfDay()` / `Carbon::today()`: it asks
 * here, and a guard test (tests/Unit/Guards/DaysAndWeeksComeFromTheBoundariesTest) fails on a new line that does not.
 *
 *  - range(): [start, end) of the day, the week, the month or a half month that holds a moment; the end is the START of the next one, so a query says
 *    `>= start and < end` and no second is lost or counted twice.
 *  - window(): the same as [start, last microsecond], the shape `[startOfDay(), endOfDay()]` had, for a reader that cannot say `<`.
 *  - today(): the date (Y-m-d, GMT) that keys a "day" row (a claim, a ledger line, a period).
 *  - startOfDate(): the instant a stored calendar date (`2026-12-02`, the first or last day of an event round) starts.
 *
 * Both range() and window() hand the instants back in the STORAGE zone (config app.timezone): the same instants, so a query binds them right whatever
 * that zone is. The date helpers (today(), startOfDate()) are GMT.
 *
 * THE WEEK THAT WAS OPEN WHEN THIS SHIPPED. A server whose old week was not Sunday-to-Saturday (a week that began on a Saturday) must not have a week cut or
 * stretched in the middle: the migration that ships this writes the `week_cutover` setting once (planCutover()). The old week ends on its own old edge, the
 * days between that edge and the next Sunday are counted in the FIRST new week, which starts the day after the old one ended and ends on the first Saturday
 * that makes it at least 7 days long (Saturday-to-Friday servers: Saturday to the Saturday after, 8 days), and from then on the weeks are Sunday to
 * Saturday. The 7 days before the old week (old_start - 7 to old_start) stay one whole week too, so a week the old schedule never paid is still paid whole; the Sunday weeks before that stop at old_start - 7. Nobody's number that was shown changes and nobody loses a day.
 */
final class Boundaries
{
    public const DAY = 'day';

    public const WEEK = 'week';

    public const MONTH = 'month';

    public const FIFTEEN_DAYS = 'fifteen_days';

    /** the setting the data migration writes once: JSON {old_start, old_end, first_start, first_end} (Y-m-d, GMT) */
    public const CUTOVER_KEY = 'week_cutover';

    /** shared cache: the stored cutover (or "none"), for a minute: it is written once in the life of a server */
    private const CACHE_KEY = 'boundaries:week_cutover';

    /** @var array{old_start:string,old_end:string,first_start:string,first_end:string}|false|null null = not read yet, false = the read ANSWERED that there is none (a read that failed is never kept: it is asked again) */
    private static array|false|null $cutover = null;

    /** the date (Y-m-d, GMT) of $at (now) */
    public static function today(?CarbonInterface $at = null): string
    {
        return self::utc($at)->format('Y-m-d');
    }

    /** The instant (storage zone) a calendar date starts at: 00:00 GMT of that date. */
    public static function startOfDate(CarbonInterface|string $date): Carbon
    {
        $day = $date instanceof CarbonInterface ? $date->format('Y-m-d') : Carbon::parse($date, 'UTC')->format('Y-m-d');

        return self::stored(CarbonImmutable::createFromFormat('Y-m-d H:i:s', $day . ' 00:00:00', 'UTC'));
    }

    /**
     * [start, nextStart) of the day, the week (Sunday to Saturday), the month, or the half month (1st to 15th, 16th to the end) that holds $at (now).
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function range(string $unit = self::DAY, ?CarbonInterface $at = null): array
    {
        $day = self::utc($at)->startOfDay();

        [$start, $end] = match ($unit) {
            self::DAY => [$day, $day->addDay()],
            self::WEEK => self::week($day),
            self::MONTH => [$day->startOfMonth(), $day->startOfMonth()->addMonthNoOverflow()],
            self::FIFTEEN_DAYS => $day->day <= 15
                ? [$day->startOfMonth(), $day->startOfMonth()->addDays(15)]
                : [$day->startOfMonth()->addDays(15), $day->startOfMonth()->addMonthNoOverflow()],
            default => throw new \InvalidArgumentException("A boundary is 'day', 'week', 'month' or 'fifteen_days'."),
        };

        return [self::stored($start), self::stored($end)];
    }

    /**
     * [start, last microsecond] of the same window, in the storage zone.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function window(string $unit = self::DAY, ?CarbonInterface $at = null): array
    {
        [$start, $end] = self::range($unit, $at);

        return [$start, $end->copy()->subMicrosecond()];
    }

    /**
     * The first new week for an old week that did not start on Sunday, as the data migration writes it; null when the old week started on Sunday (nothing to
     * carry). $oldStartDay is the Carbon day number of the old first day (0 Sunday .. 6 Saturday); the old week is the 7 days from it that hold $now.
     *
     * @return array{old_start:string,old_end:string,first_start:string,first_end:string}|null
     */
    public static function planCutover(CarbonInterface $now, int $oldStartDay): ?array
    {
        if ($oldStartDay === 0 || $oldStartDay < 0 || $oldStartDay > 6) {
            return null;
        }
        $day = self::utc($now)->startOfDay();
        $start = $day->subDays(($day->dayOfWeek - $oldStartDay + 7) % 7);

        return self::cutoverFrom($start, $start->addDays(6));
    }

    /**
     * The same plan from an old week whose first and last day are known (the old per-feature freezes wrote them).
     *
     * @return array{old_start:string,old_end:string,first_start:string,first_end:string}
     */
    public static function cutoverFrom(CarbonInterface $oldStart, CarbonInterface $oldEnd): array
    {
        $start = self::utc($oldStart)->startOfDay();
        $end = self::utc($oldEnd)->startOfDay();
        $first = $end->addDay();
        $last = $first->addDays(6);
        $last = $last->addDays((6 - $last->dayOfWeek + 7) % 7); // up to the Saturday

        return [
            'old_start' => $start->format('Y-m-d'),
            'old_end' => $end->format('Y-m-d'),
            'first_start' => $first->format('Y-m-d'),
            'first_end' => $last->format('Y-m-d'),
        ];
    }

    /** the stored cutover, null when the server's weeks were always Sunday to Saturday; never throws (a boot with no database answers null) */
    public static function cutover(): ?array
    {
        if (self::$cutover === null) {
            $read = self::read();
            if ($read === null) {
                return null; // the database or the cache did not answer: nothing is remembered, the next call asks again
            }
            self::$cutover = $read;
        }

        return self::$cutover === false ? null : self::$cutover;
    }

    /** forget what was read (the migration that wrote the cutover, a test) */
    public static function flush(): void
    {
        self::$cutover = null;
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (\Throwable) {
        }
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private static function week(CarbonImmutable $day): array
    {
        $sunday = $day->subDays($day->dayOfWeek);
        $start = $sunday;
        $end = $sunday->addDays(7);
        $cut = self::cutover();
        if ($cut === null) {
            return [$start, $end];
        }

        $date = $day->format('Y-m-d');
        if ($date >= $cut['old_start'] && $date <= $cut['old_end']) {
            return [self::at($cut['old_start']), self::at($cut['old_end'])->addDay()];
        }
        if ($date >= $cut['first_start'] && $date <= $cut['first_end']) {
            return [self::at($cut['first_start']), self::at($cut['first_end'])->addDay()];
        }
        $oldStart = self::at($cut['old_start']);
        $before = $oldStart->subDays(7);
        if ($date >= $before->format('Y-m-d') && $date < $cut['old_start']) {
            return [$before, $oldStart]; // the week before the open one keeps its real 7 days: the old schedule may not have paid it before the upgrade
        }
        if ($start->lt($before) && $end->gt($before)) {
            $end = $before; // the Sunday weeks before it stop where it starts
        }

        return [$start, $end];
    }

    /** @return array{old_start:string,old_end:string,first_start:string,first_end:string}|false|null false = there is none, null = the read failed */
    private static function read(): array|false|null
    {
        try {
            $raw = Cache::remember(self::CACHE_KEY, 60, function (): string {
                $value = DB::table('settings')->where('key', self::CUTOVER_KEY)->value('value');

                return is_string($value) ? $value : '';
            });
        } catch (\Throwable) {
            return null;
        }
        $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        if (! is_array($data)) {
            return false;
        }
        foreach (['old_start', 'old_end', 'first_start', 'first_end'] as $k) {
            if (! isset($data[$k]) || ! is_string($data[$k]) || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $data[$k]) !== 1) {
                return false;
            }
        }

        return ['old_start' => $data['old_start'], 'old_end' => $data['old_end'], 'first_start' => $data['first_start'], 'first_end' => $data['first_end']];
    }

    private static function utc(?CarbonInterface $at): CarbonImmutable
    {
        return CarbonImmutable::instance(($at ?? Carbon::now())->toDateTime())->utc();
    }

    private static function at(string $date): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d H:i:s', $date . ' 00:00:00', 'UTC');
    }

    private static function stored(CarbonInterface $at): Carbon
    {
        return Carbon::instance($at->toDateTime())->setTimezone((string) config('app.timezone', 'UTC'));
    }
}
