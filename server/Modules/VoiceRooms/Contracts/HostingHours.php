<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Contracts;

use App\Admin\Support\DashboardCardScope;
use DateTimeInterface;

/**
 * The hours a user spent on the mic of a voice room (the `live_times` log, which the rooms write when somebody takes and leaves a seat).
 * The rooms' dashboards chart them and close the open timer when a user's day ends; the agencies pay salaries on them and ask by name
 * (`mic_hours.*` on FeatureCalls, registered by the rooms).
 */
interface HostingHours
{
    /**
     * Closes the open mic timer(s) of the user, whatever day they were opened, by the server's clock (a session over midnight is cut at every midnight of
     * the app timezone, one row per day), and answers the hours he has done today; null when he has no open timer.
     */
    public function closeTodayTimer(int $userId): ?float;

    /** the hours done today (all the user's rows created today, open or closed) */
    public function hoursToday(int $userId): float;

    /** the hours of the rows created between $from and $to (both inclusive) */
    public function hoursBetween(int $userId, DateTimeInterface|string $from, DateTimeInterface|string $to): float;

    /** the hours of the rows created in this month of this year */
    public function hoursInMonth(int $userId, int $year, int $month): float;

    /** the hours of the rows created on this calendar day */
    public function hoursOnDate(int $userId, string $date): float;

    /** on how many distinct days up to and including $date the user's hours of that day reached the `hours_days` setting (MicDayTimer::requiredHours) */
    public function daysWithHoursUpTo(int $userId, string $date): int;

    /**
     * The totals of a salary window: ['hnum' => the hours, 'dnum' => the days whose hours reached the `hours_days` setting], or null when the user has no row in it.
     *
     * @return array{uid:int,hnum:int|float|string,dnum:int}|null hnum as the log keeps it (a decimal string): the salary engine prints it
     */
    public function windowTotals(int $userId, DateTimeInterface|string $from, DateTimeInterface|string $to): ?array;

    /** deletes the rows created this month of this year (the month's hours start again) */
    public function removeMonth(int $userId): void;

    /**
     * How many DISTINCT room owners hosted in each bucket of a period.
     *
     * @param  'day'|'week'|'month'  $period  day: the last 7 days (keys 'Y-m-d'), week: the last 4 weeks (keys 'YYYY-Www', the week of the year counted from Sunday: the week runs Sunday to Saturday),
     *                                         month: the last 6 months (keys 'Y-m')
     * @param  bool  $everyone  the owner's own dashboard: every country; else narrowed to the account's countries through $scope
     * @return array<string,int> bucket key => distinct owners; a bucket with none may be absent
     */
    public function activeOwnersByPeriod(string $period, DashboardCardScope $scope, bool $everyone): array;

    /** all the hours the user ever did */
    public function hoursTotal(int $userId): float;

    /**
     * On how many days of the window the day $date (one day of it) counts: the groups of that day whose total is above one hour. The
     * agency's daily list asks it for each day of its thirty.
     */
    public function daysOnDate(int $userId, DateTimeInterface|string $from, DateTimeInterface|string $to, string $date): int;

    /** the hours of the rows created on $date, inside the window $from..$to */
    public function hoursOnDateInWindow(int $userId, DateTimeInterface|string $from, DateTimeInterface|string $to, string $date): float;

    /** over the users, the days of this month on which each did at least one hour in all, added up */
    public function daysInMonthForUsers(array $userIds): int;

    /** over the users, the hours of this month */
    public function hoursInMonthForUsers(array $userIds): float;

    /**
     * the hours of each day of the window, oldest day first.
     *
     * @return list<array{hours:float,date:string}>
     */
    public function dailyHours(int $userId, DateTimeInterface|string $from, DateTimeInterface|string $to): array;

    /**
     * The hours of many users, each over its own window: [userId => [from, to]] in, [userId => hours] out (a user with no row is absent).
     *
     * @param  array<int,array{0:DateTimeInterface|string,1:DateTimeInterface|string}>  $windows
     * @return array<int,float>
     */
    public function hoursByUserWindows(array $windows): array;

    /**
     * How many days of the month the user did at least $minHours (or, with $strictlyMore, more than it) in all.
     */
    public function qualifiedDaysInMonth(int $userId, int $year, int $month, float $minHours, bool $strictlyMore = false): int;

    /**
     * The busiest hour of today across the users $narrowUsers keeps: the hour of the day (two digits), how many sessions started in it and
     * their hours, or null when nobody hosted today. $narrowUsers gets the query of the users of the sessions and returns it narrowed.
     *
     * @param  \Closure(mixed): mixed  $narrowUsers
     * @return array{hour:string,sessions:int,duration:float}|null
     */
    public function busiestHourToday(\Closure $narrowUsers): ?array;
}
