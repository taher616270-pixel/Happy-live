<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Support;

use Carbon\Carbon;

/**
 * The month a target screen is asked for: `year` a four-digit whole number and `month` 1 to 12, each this month's when not sent. Anything
 * else is refused before a query is built (11-21: `year` and `month` went into a raw SQL string as the request wrote them).
 */
final class TargetMonth
{
    /** @return array{0:int,1:int}|null [year, month], or null when either is not one */
    public static function of(mixed $year, mixed $month): ?array
    {
        $now = Carbon::now();
        $y = self::whole($year ?? $now->year);
        $m = self::whole($month ?? $now->month);
        if ($y === null || $m === null || $y < 1000 || $y > 9999 || $m < 1 || $m > 12) {
            return null;
        }

        return [$y, $m];
    }

    /**
     * The month a request names, as sent: true when the year and the month are each absent (null, or "" which the request has made null)
     * or a real one. For a screen whose "no month" means something of its own (every month, the open period): it checks, and reads on.
     */
    public static function sentAreMonths(mixed $year, mixed $month): bool
    {
        if ($year !== null) {
            $y = self::whole($year);
            if ($y === null || $y < 1000 || $y > 9999) {
                return false;
            }
        }
        if ($month !== null) {
            $m = self::whole($month);
            if ($m === null || $m < 1 || $m > 12) {
                return false;
            }
        }

        return true;
    }

    /**
     * [year, month] of the current request, or this month's when either is not one: for the readers deep under a screen (a user's salary
     * row, his days of the month) - the screen itself has refused a bad value already.
     *
     * @return array{0:int,1:int}
     */
    public static function ofRequestOrNow(): array
    {
        $request = request();

        return self::of($request->input('year'), $request->input('month')) ?? [(int) Carbon::now()->year, (int) Carbon::now()->month];
    }

    /**
     * A panel screen's month filter: a year or month that is not one is dropped from the request (so every reader of request('month')
     * below sees none) and the admin is told, instead of a 500. True when the request named no bad value.
     */
    public static function panelFilter(\Illuminate\Http\Request $request): bool
    {
        $yearIsOne = self::sentAreMonths($request->input('year'), null);
        $monthIsOne = self::sentAreMonths(null, $request->input('month'));
        if ($yearIsOne && $monthIsOne) {
            return true;
        }
        // only the value that is not one goes: a real year stays when the month is bad (Mariam 11-21), and the other way round. It is
        // removed from every bag the request reads, not set to null: a key kept as null made request('month', now()->month) read null and
        // has('month') true (Mariam's review of 1.8.27: the reports read month 0 and "month IS NULL")
        self::drop($request, ...array_merge($yearIsOne ? [] : ['year'], $monthIsOne ? [] : ['month']));
        if (function_exists('admin_error')) {
            admin_error(__('validation.integer', ['attribute' => 'year / month']));
        }

        return false;
    }

    /** removes the keys from every bag the request reads (the query, a form body, a JSON body): a reader's own default is read after */
    public static function drop(\Illuminate\Http\Request $request, string ...$keys): void
    {
        foreach ($keys as $key) {
            $request->query->remove($key);
            $request->request->remove($key);
            if ($request->isJson()) {
                $request->json()->remove($key);
            }
        }
    }

    /** a list's page: 1 when not sent, a whole number from 1 (up to six digits); anything else ("1'", "0", "-2", "1.5") is null */
    public static function page(mixed $page): ?int
    {
        if ($page === null) {
            return 1;
        }
        if (is_int($page)) {
            return $page >= 1 ? $page : null;
        }
        if (is_string($page) && preg_match('/^\d{1,6}$/D', $page) === 1 && (int) $page >= 1) {
            return (int) $page;
        }

        return null;
    }

    /** "2026" or 2026 is 2026; "2026abc", "1 OR 1=1", 4.5, an array are not a whole number */
    private static function whole(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && preg_match('/^\d{1,4}$/D', $value) === 1) {
            return (int) $value;
        }

        return null;
    }
}
