<?php

namespace Modules\AgencyApp\Services\Earnings;

use App\Support\Boundaries;
use App\Helpers\Common;
use Modules\AgencyApp\Support\TargetPeriod;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Which of the four windows the agency target (تارجت الوكالات) is currently
 * running on, and what a window of that length is allowed to ask a host for.
 *
 * The boundaries themselves are NOT redefined here - they come from
 * Modules\AgencyApp\Support\TargetPeriod, the same class the room target reads, which is the
 * whole point: the owner asked for the room target's system, not for a second
 * system that looks like it.
 *
 * DEFAULT IS MONTHLY, and that is load-bearing. Every agency target that has
 * ever been calculated - 30 rows across the five live databases on 2026-09-06 -
 * was calculated over a calendar month, and user_target/user_target_earnings are
 * still keyed by (month, year) everywhere they are read. An unset, empty or
 * unrecognised setting therefore has to resolve to monthly, under which the
 * period window is exactly the (month, year) those rows already carry and not
 * one number on any screen moves.
 *
 * THE OWNER'S RULE on what a window may require (approved 2026-09-06):
 *   "اليومي والأسبوعي: الأيام والساعات ما تنطبقش عليهم"
 *   "الريلز واللحظات: ما تنطبقش عليهم برضه"
 * Over a day or a week, a monthly "20 days live" or "30 reels" requirement is
 * not merely hard, it is arithmetically impossible - a daily window has one
 * day in it. "Does not apply" is therefore read as SATISFIED, not as
 * EXCLUDED FROM THE SUM: the five shares (diamonds/hours/days/moments/reels)
 * are validated to add up to 100 on the Salary Distribution Ratio page, so
 * dropping four of them from the sum would pay a daily host only the diamonds
 * share - typically half - for hitting the very same diamond tier. Granting
 * them instead means a daily/weekly host who reaches the tier is paid the full
 * 100%, which is what "the requirement does not apply to them" means in money.
 */
final class AgencyTargetPeriod
{
    /** Panel setting (Salary Distribution Ratio page). */
    public const SETTING_KEY = 'agency_target_period';

    /**
     * The most live days a target on each period can possibly ask for.
     *
     * The 2026-09-06 rule waived the hours and days requirements on the short
     * periods, because a one-day window cannot satisfy a monthly "20 days live"
     * quota. That paid a daily host two shares for doing nothing. The owner
     * replaced it on 2026-09-07: the quota is bounded by the window instead of
     * waived, so hours and days apply on every period and a daily target simply
     * cannot ask for more than one day.
     *
     * Monthly is 30 rather than 31: it is the number an operator can always
     * satisfy, in every month of the year. 31 would be unreachable in eleven of
     * them.
     */
    public const MAX_DAYS = [
        TargetPeriod::DAILY => 1,
        TargetPeriod::WEEKLY => 7,
        TargetPeriod::FIFTEEN_DAYS => 15,
        TargetPeriod::MONTHLY => 30,
    ];

    public static function type(): string
    {
        return TargetPeriod::normalize(
            Common::getSettingValue(self::SETTING_KEY),
            TargetPeriod::MONTHLY
        );
    }

    /**
     * [start, end] of the window containing $at, on the configured type.
     *
     * @param string|null $periodType THE PERIOD THAT ACTUALLY RAN, when it is
     *        not the live one (voice-room/meow-live-backend#214). The one
     *        caller that needs this is SettleTargetSystemSwitch, closing a
     *        tiered window that predates a switch to units: by the time it
     *        runs, agency_target_system already says 'unit' and the live
     *        period no longer has to describe what the OUTGOING window
     *        actually ran on - see UnitTargetSystemChange.from_period. Every
     *        other caller passes null and gets exactly today's self::type().
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function bounds(?CarbonInterface $at = null, ?string $periodType = null): array
    {
        return TargetPeriod::bounds($periodType ?? self::type(), $at);
    }

    /**
     * [start, end] of the window that a report or an engine run for
     * (month, year) is asking about.
     *
     * The requested month is the month we are standing in => the window we are
     * standing in. An earlier month has no "current" window, so what it means
     * is that month's LAST window - which under the default monthly period is
     * the whole month, exactly the pair every stored row already carries.
     *
     * day is pinned to 1 before endOfMonth() because createFromDate() with a
     * null day defaults to TODAY's day-of-month, which overflows a shorter
     * requested month into the next one (June, 30 days, asked for on the 31st
     * becomes July 1st) and silently moves every window derived from it.
     *
     * Both the engine (HostEarningsService) and the host-center report read
     * their window from here, so the diamonds the screen shows and the
     * diamonds the salary was computed from cannot describe two different
     * windows.
     *
     * @param string|null $periodType see bounds() - passed straight through.
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function boundsForMonth(int $month, int $year, ?string $periodType = null): array
    {
        $now = Carbon::now();

        $anchor = ($month === (int) $now->month && $year === (int) $now->year)
            ? $now
            : Boundaries::window(Boundaries::MONTH, Boundaries::startOfDate(sprintf('%04d-%02d-01', $year, $month)))[1];

        return self::bounds($anchor, $periodType);
    }

    /**
     * The (month, year) a window's rows are filed under: the month of its
     * first day. THE ONE ANSWER for every writer of user_target.add_month and
     * user_target_earnings.month.
     *
     * The month is part of the salary row's lookup key, so it has to be a
     * property of the window and not of the clock. It used to be "the month the
     * sweep is running in", and a weekly window that opens on 31 August is swept
     * in August and again in September: the September sweep missed the August
     * row, opened a second one for the same window, and the creating observer
     * credited the tier to the wallet a second time
     * (voice-room/meow-live-backend#48).
     *
     * The first day, not the last, because it is what boundsForMonth() hands
     * back for an earlier month (that month's last window starts inside it) and
     * what period_start already equals on every monthly row. Under monthly,
     * daily and fifteen_days a window never leaves its month, so this is the
     * month those rows have always carried.
     *
     * @return array{0: int, 1: int}
     */
    public static function filedMonth(CarbonInterface $windowStart): array
    {
        return [(int) $windowStart->month, (int) $windowStart->year];
    }

    /**
     * Narrow a user_target query that is already filtered on the
     * (add_month, add_year) pair every row is keyed by down to the ONE window
     * that (month, year) resolves to.
     *
     * UNDER MONTHLY THIS RETURNS THE QUERY UNTOUCHED, and that is the entire
     * safety argument: the month IS the window, so no clause is appended and
     * the three agency-profile screens run character-for-character the SQL
     * they have always run. The clause only ever appears once an operator
     * moves agency_target_period to a shorter period, under which
     * (add_month, add_year) alone selects every window the month holds -
     * thirty rows for a daily period, on a screen whose row template reads
     * targets->first() and renders exactly one.
     *
     * The bounds come from boundsForMonth(), the same call HostEarningsService
     * resolves its write window from, so the row the screen shows and the row
     * the salary was computed from cannot be two different windows.
     *
     * @template T of \Illuminate\Database\Eloquent\Builder
     * @param  T  $query
     * @return T
     */
    public static function scopeWindow($query, int $month, int $year)
    {
        if (self::type() === TargetPeriod::MONTHLY) {
            return $query;
        }

        [$start, $end] = self::boundsForMonth($month, $year);

        return $query->whereBetween('period_start', [$start->toDateString(), $end->toDateString()]);
    }

    /**
     * What the window a (month, year) screen is actually showing should be
     * called, or null when the month IS the window and the month's own name
     * is already the truth.
     *
     * boundsForMonth() answers an earlier month with that month's LAST window
     * (see its docblock - that is deliberate, and it is what the salary engine
     * used). On a short period that makes an "August" report a report on the
     * 31st of August, and today the screen says "August" over it. Naming the
     * window is the honest fix that moves no number; widening the report to
     * the whole month would move several, and is the owner's call, not ours.
     */
    public static function windowLabel(int $month, int $year): ?string
    {
        if (self::type() === TargetPeriod::MONTHLY) {
            return null;
        }

        [$start, $end] = self::boundsForMonth($month, $year);

        return $start->isSameDay($end)
            ? $start->toDateString()
            : $start->toDateString() . ' - ' . $end->toDateString();
    }

    /**
     * The ceiling a target's "days live" requirement may be set to on the
     * configured period. Enforced where the target is edited, so the engine
     * never has to reason about an unreachable quota.
     */
    public static function maxDays(?string $type = null): int
    {
        $type = TargetPeriod::normalize($type ?? self::type(), TargetPeriod::MONTHLY);

        return self::MAX_DAYS[$type] ?? self::MAX_DAYS[TargetPeriod::MONTHLY];
    }

    /**
     * The ceiling a target's "hours live" requirement may be set to.
     *
     * "Hours can be required on every period" was read as "hours have no
     * ceiling", and the form accepted 100 hours on a daily target - a quota
     * no host can meet, because the day it is measured over holds 24. The
     * bound is the same one days have, in hours.
     */
    public static function maxHours(?string $type = null): int
    {
        return self::maxDays($type) * 24;
    }
}
