<?php

declare(strict_types=1);

namespace App\Support;

use App\helper\TimeHelper;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Who counts as active, in one place. "Opened the app on a day" = any row of user_activity_days for that day (a request, a sign-in, an app open).
 * A person counts once however many rows he has, and a deleted account still counts: the question is who was active, not who is still here.
 *
 *   d  today: opened the app today
 *   w  this week: opened the app EVERY day from the Sunday of the week up to today
 *   m  this month: opened the app at least once in EVERY week of the month, from the 1st up to today (the weeks run Sunday to Saturday;
 *      the first and the last are the parts that fall inside the month)
 *
 * back = 1 is the whole period before (yesterday / last week / last month), judged by the same rule. Online now is OnlineNow.
 */
final class ActiveUsers
{
    public const PERIODS = ['d', 'w', 'm'];

    /** the Sunday of the week that holds $day */
    public static function weekStart(Carbon $day): Carbon
    {
        return $day->copy()->startOfWeek(TimeHelper::startOfWeekConst())->startOfDay();
    }

    /** @return array{0:Carbon,1:Carbon} the first and the last day of the period (inclusive) */
    public static function range(string $period, int $back = 0): array
    {
        $today = now()->startOfDay();

        return match ($period) {
            'd' => [$today->copy()->subDays($back), $today->copy()->subDays($back)],
            'w' => $back === 0
                ? [self::weekStart($today), $today]
                : [self::weekStart($today)->subDays(7), self::weekStart($today)->subDay()],
            'm' => $back === 0
                ? [$today->copy()->startOfMonth(), $today]
                : [$today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth()->startOfDay()],
            default => throw new \InvalidArgumentException("Unknown period $period"),
        };
    }

    /** @return list<array{0:string,1:string}> the weeks of a month period: consecutive [from, to] days, cut where the panel's week starts */
    public static function weeks(Carbon $from, Carbon $to): array
    {
        $out = [];
        for ($start = $from->copy(); $start->lte($to);) {
            $end = self::weekStart($start)->addDays(6);
            $end = $end->gt($to) ? $to->copy() : $end;
            $out[] = [$start->toDateString(), $end->toDateString()];
            $start = $end->copy()->addDay();
        }

        return $out;
    }

    /** the activity rows of the days in [from, to]; $users (optional) narrows them to a scope's people, deleted ones included */
    public static function within(Carbon|string $from, Carbon|string $to, ?EloquentBuilder $users = null): Builder
    {
        $q = DB::table('user_activity_days')->whereBetween('day', [self::date($from), self::date($to)]);

        return $users === null ? $q : $q->whereIn('user_id', (clone $users)->select('id'));
    }

    /** the people active in the period, once each: a query of distinct user_id */
    public static function ids(string $period, int $back = 0, ?EloquentBuilder $users = null): Builder
    {
        [$from, $to] = self::range($period, $back);

        if ($period === 'd') {
            return self::within($from, $to, $users)->select('user_id')->distinct();
        }
        if ($period === 'w') {
            $days = (int) $from->diffInDays($to) + 1;

            return self::within($from, $to, $users)->select('user_id')->groupBy('user_id')->havingRaw('COUNT(DISTINCT day) = ?', [$days]);
        }

        $weeks = self::weeks($from, $to);
        $q = self::within($weeks[0][0], $weeks[0][1], $users)->select('user_id')->distinct();
        foreach (array_slice($weeks, 1) as [$a, $b]) {
            $q->whereIn('user_id', self::within($a, $b, $users)->select('user_id'));
        }

        return $q;
    }

    public static function count(string $period, int $back = 0, ?EloquentBuilder $users = null): int
    {
        return (int) DB::query()->fromSub(self::ids($period, $back, $users), 'a')->count();
    }

    private static function date(Carbon|string $d): string
    {
        return $d instanceof Carbon ? $d->toDateString() : $d;
    }
}
