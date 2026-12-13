<?php

namespace Modules\AgencyApp\Support;

use App\Support\Boundaries;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * THE definition of a target period, for every target feature that has one.
 *
 * The room target (تارجت الغرفة) shipped these four windows first and the
 * agency target (تارجت الوكالات) now runs on the same four. The owner's
 * condition on that was explicit: "لازم تشتغل بنظام عالمي معروف علشان ما
 * نتلخبطش" — so a period is a CALENDAR window, never "15 days from whenever
 * this row happened to be created". Two rooms, or two agencies, or a room and
 * an agency, that are inside the same period are inside the SAME window down
 * to the second.
 *
 * The four windows:
 *   daily        [00:00:00 .. 23:59:59] of today.
 *   weekly       Sunday 00:00:00 .. Saturday 23:59:59 for every server (owner 11-26, #1314): no setting moves it. The week that was open when the
 *                fixed week shipped on a server with another old week is kept by App\Support\Boundaries (the `week_cutover` setting the upgrade writes
 *                once): the ranking, this target and the host level read that one place, so none of them can start the week on another day.
 *   fifteen_days the 1st..15th and the 16th..end-of-month halves of the
 *                calendar month. Two fixed windows per month, identical for
 *                every row, rather than a rolling 15 days from a first gift.
 *   monthly      the calendar month.
 *
 * Nothing here reads a setting to decide WHICH type applies — each feature
 * owns that choice (roomtarget_type / agency_target_period) and passes the
 * answer in. This class only answers "given that type, where does the window
 * start and end". That split is what stops the two features drifting: there is
 * one implementation of the boundary and two callers of it, not two
 * implementations that agree today.
 */
final class TargetPeriod
{
    public const DAILY = 'daily';
    public const WEEKLY = 'weekly';
    public const FIFTEEN_DAYS = 'fifteen_days';
    public const MONTHLY = 'monthly';

    public const TYPES = [self::DAILY, self::WEEKLY, self::FIFTEEN_DAYS, self::MONTHLY];

    /**
     * The keys the first freeze (`salary:freeze-legacy-week`) used to write. Nothing reads them any more: the week that was open is the `week_cutover` setting
     * (App\Support\Boundaries). They stay named here because they are protected (no settings page writes them) and the upgrade honours one that is still on a
     * server while its week is open.
     */
    public const LEGACY_START_KEY = 'target_week_legacy_start';

    public const OPEN_START_KEY = 'target_week_open_start';

    public const CUTOVER_KEY = 'target_week_cutover';

    public const HOST_LEVEL_OPEN_START_KEY = 'target_week_host_level_open_start';

    /** the container key of the closed weekly windows read (once a minute at most, and never across two applications: a test has its own) */
    private const SETTLED = 'agencies.target_period.settled_weekly';

    public const CUTOVER_KEYS = [self::LEGACY_START_KEY, self::OPEN_START_KEY, self::CUTOVER_KEY, self::HOST_LEVEL_OPEN_START_KEY];


    /**
     * [start, end] of the window of $type that contains $at (now by default).
     *
     * An unknown type falls back to daily, which is the arm the room target's
     * own match() has always fallen through to; callers that cannot afford
     * that fallback (the agency target, where a stray value would start
     * slicing the month into days) normalize() first with their own default.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function bounds(string $type, ?CarbonInterface $at = null): array
    {
        return match ($type) {
            self::WEEKLY => self::weeklyBounds($at),
            self::FIFTEEN_DAYS => Boundaries::window(Boundaries::FIFTEEN_DAYS, $at),
            self::MONTHLY => Boundaries::window(Boundaries::MONTH, $at),
            default => Boundaries::window(Boundaries::DAY, $at),
        };
    }

    /** A stored value that is not one of the four, with the caller's own default. */
    public static function normalize(?string $type, string $default = self::MONTHLY): string
    {
        return in_array($type, self::TYPES, true) ? $type : $default;
    }

    /**
     * The first instant of the window AFTER the one containing $at — i.e. the
     * moment the current period rolls over. Derived by stepping one second
     * past the current end and re-asking, so it can never disagree with
     * bounds() about where the boundary is.
     */
    public static function nextStart(string $type, ?CarbonInterface $at = null): Carbon
    {
        [, $end] = self::bounds($type, $at);

        return self::bounds($type, $end->copy()->addSecond())[0];
    }

    /** forget the settled windows read so far (a window was just closed in this process, or a test wrote one) */
    public static function forgetSettled(): void
    {
        app()->forgetInstance(self::SETTLED);
    }

    /**
     * The week of App\Support\Boundaries, less the days that are already inside a weekly window that was closed and paid (target_earning_window_closes):
     *  - a day inside a closed window is in THAT window (its key is the one it was paid under);
     *  - a window never starts before the day after a closed one nor ends after the day before the next one, so no day is in two windows.
     * This is what keeps a day paid once whatever the order the code and the cutover reached a server in (Nuo: the Sunday weeks served from 11-28 as a
     * one-day window 11-28 that was closed and paid, then 11-29..; the cutover then says the open week is 11-28..12-04, and the open window is 11-29..12-04
     * under the key 11-29 it already has, six days, paid once). Boundaries is the one definition of the week; the ledger of closed windows is the one record
     * of what was paid, and the only thing here that reads it.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private static function weeklyBounds(?CarbonInterface $at): array
    {
        [$start, $end] = Boundaries::window(Boundaries::WEEK, $at);
        $day = Boundaries::startOfDate(Boundaries::today($at));
        foreach (self::settledWindows() as [$settledStart, $settledEnd]) {
            if ($settledEnd->lt($start) || $settledStart->gt($end)) {
                continue;   // a closed window that ends before this one starts, or starts after it ends, is no business of it
            }
            if ($day->betweenIncluded($settledStart, $settledEnd)) {
                return [$settledStart->copy(), Boundaries::window(Boundaries::DAY, $settledEnd)[1]];
            }
            if ($day->gt($settledEnd)) {
                $start = Boundaries::range(Boundaries::DAY, $settledEnd)[1];
            } elseif ($day->lt($settledStart)) {
                $end = Boundaries::range(Boundaries::DAY, $settledStart)[0]->copy()->subMicrosecond();
            }
        }

        return [$start, $end];
    }

    /** @return list<array{0: Carbon, 1: Carbon}> the weekly windows closed, oldest first (first and last DAY of each, at 00:00); none on a database without the ledger */
    private static function settledWindows(): array
    {
        $now = time();
        $held = app()->bound(self::SETTLED) ? app(self::SETTLED) : null;
        if (is_array($held) && $now - $held['at'] < 60) {
            return $held['rows'];
        }
        try {
            $rows = DB::table('target_earning_window_closes')
                ->where('period_type', self::WEEKLY)
                ->where('status', 'closed')
                ->whereNotNull('window_end')
                ->orderBy('window_start')
                ->get(['window_start', 'window_end']);
        } catch (\Throwable) {
            return [];   // no database or no table (package:discover, a server without the agencies' tables): nothing was paid
        }
        $settled = $rows->map(fn ($r) => [Boundaries::startOfDate(substr((string) $r->window_start, 0, 10)), Boundaries::startOfDate(substr((string) $r->window_end, 0, 10))])->all();
        app()->instance(self::SETTLED, ['at' => $now, 'rows' => $settled]);

        return $settled;
    }
}
