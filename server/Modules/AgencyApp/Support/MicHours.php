<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Support;

use App\Support\FeatureCalls;
use DateTimeInterface;

/**
 * The hours a user spent on a mic, as the agencies' salaries read them. The live voice rooms answer by name (`mic_hours.*` on FeatureCalls);
 * a server without them answers nothing: nobody hosted, every number is zero.
 */
final class MicHours
{
    /** whether anything answers the mic hours (the voice rooms are installed) */
    public function installed(): bool
    {
        return FeatureCalls::has('mic_hours.hours_today');
    }

    public function hoursToday(int $userId): float
    {
        return (float) FeatureCalls::call('mic_hours.hours_today', 0.0, $userId);
    }

    public function hoursBetween(int $userId, DateTimeInterface|string $from, DateTimeInterface|string $to): float
    {
        return (float) FeatureCalls::call('mic_hours.hours_between', 0.0, $userId, $from, $to);
    }

    public function hoursInMonth(int $userId, int $year, int $month): float
    {
        return (float) FeatureCalls::call('mic_hours.hours_in_month', 0.0, $userId, $year, $month);
    }

    public function hoursOnDate(int $userId, string $date): float
    {
        return (float) FeatureCalls::call('mic_hours.hours_on_date', 0.0, $userId, $date);
    }

    public function daysWithHoursUpTo(int $userId, string $date): int
    {
        return (int) FeatureCalls::call('mic_hours.days_with_hours_up_to', 0, $userId, $date);
    }

    /** @return array{uid:int,hnum:int|float|string,dnum:int}|null */
    public function windowTotals(int $userId, DateTimeInterface|string $from, DateTimeInterface|string $to): ?array
    {
        return FeatureCalls::call('mic_hours.window_totals', null, $userId, $from, $to);
    }

    public function hoursTotal(int $userId): float
    {
        return (float) FeatureCalls::call('mic_hours.hours_total', 0.0, $userId);
    }

    public function daysOnDate(int $userId, DateTimeInterface|string $from, DateTimeInterface|string $to, string $date): int
    {
        return (int) FeatureCalls::call('mic_hours.days_on_date', 0, $userId, $from, $to, $date);
    }

    public function hoursOnDateInWindow(int $userId, DateTimeInterface|string $from, DateTimeInterface|string $to, string $date): float
    {
        return (float) FeatureCalls::call('mic_hours.hours_on_date_in_window', 0.0, $userId, $from, $to, $date);
    }

    public function daysInMonthForUsers(array $userIds): int
    {
        return (int) FeatureCalls::call('mic_hours.days_in_month_for_users', 0, $userIds);
    }

    public function hoursInMonthForUsers(array $userIds): float
    {
        return (float) FeatureCalls::call('mic_hours.hours_in_month_for_users', 0.0, $userIds);
    }

    /** @return list<array{hours:float,date:string}> */
    public function dailyHours(int $userId, DateTimeInterface|string $from, DateTimeInterface|string $to): array
    {
        return FeatureCalls::call('mic_hours.daily_hours', [], $userId, $from, $to);
    }

    /** @return array<int,float> */
    public function hoursByUserWindows(array $windows): array
    {
        return FeatureCalls::call('mic_hours.hours_by_user_windows', [], $windows);
    }

    public function qualifiedDaysInMonth(int $userId, int $year, int $month, float $minHours, bool $strictlyMore = false): int
    {
        return (int) FeatureCalls::call('mic_hours.qualified_days_in_month', 0, $userId, $year, $month, $minHours, $strictlyMore);
    }
}
