<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Services;

use App\Admin\Support\DashboardCardScope;
use Modules\VoiceRooms\Contracts\HostingHours;
use Carbon\Carbon;
use Modules\VoiceRooms\Support\SundayWeek;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Modules\VoiceRooms\Entities\LiveTime;

/**
 * The voice rooms' answer to HostingHours: the mic hours in `live_times`, which the rooms write (MicService, RoomHands, the stream
 * webhook). The queries are the ones the agencies and the base used to run on the table themselves.
 */
final class EloquentHostingHours implements HostingHours
{
    public function closeTodayTimer(int $userId): ?float
    {
        return MicSessions::closeOpenTimers($userId);
    }

    public function hoursToday(int $userId): float
    {
        return (float) LiveTime::query()->where('uid', $userId)->where('created_at', '>=', today())->sum('hours');
    }

    public function hoursBetween(int $userId, DateTimeInterface|string $from, DateTimeInterface|string $to): float
    {
        return (float) LiveTime::query()->where('uid', $userId)->whereBetween('created_at', [$from, $to])->sum('hours');
    }

    public function hoursInMonth(int $userId, int $year, int $month): float
    {
        return (float) LiveTime::query()->where('uid', $userId)->whereYear('created_at', $year)->whereMonth('created_at', $month)->sum('hours');
    }

    public function hoursOnDate(int $userId, string $date): float
    {
        return (float) LiveTime::query()->where('uid', $userId)->whereDate('created_at', $date)->sum('hours');
    }

    public function daysWithHoursUpTo(int $userId, string $date): int
    {
        return LiveTime::query()
            ->where('uid', $userId)
            ->whereDate('created_at', '<=', $date)
            ->groupBy(DB::raw('DATE(created_at)'))
            ->havingRaw('SUM(hours) >= ?', [MicDayTimer::requiredHours()])
            ->selectRaw('DATE(created_at) as day')
            ->get()
            ->count();
    }

    public function windowTotals(int $userId, DateTimeInterface|string $from, DateTimeInterface|string $to): ?array
    {
        $row = LiveTime::query()->where('uid', $userId)->whereBetween('created_at', [$from, $to])->selectRaw('uid, sum(hours) as hnum')->groupBy('uid')->first();
        if ($row === null) {
            return null;
        }

        // the days are the DAYS that reached the setting, not the rows (a day of three short sessions is one day, a day of one long session is one)
        $days = LiveTime::query()->where('uid', $userId)->whereBetween('created_at', [$from, $to])
            ->groupBy(DB::raw('DATE(created_at)'))
            ->havingRaw('SUM(hours) >= ?', [MicDayTimer::requiredHours()])
            ->selectRaw('DATE(created_at) as day')
            ->get()
            ->count();

        return ['uid' => (int) $row->uid, 'hnum' => $row->hnum, 'dnum' => $days];
    }

    public function removeMonth(int $userId): void
    {
        LiveTime::query()->where('uid', $userId)->whereMonth('created_at', now()->month)->whereYear('created_at', now()->year)->delete();
    }

    public function activeOwnersByPeriod(string $period, DashboardCardScope $scope, bool $everyone): array
    {
        $owners = function () use ($scope, $everyone) {
            $q = DB::table('users')->join('live_times', 'users.id', '=', 'live_times.uid');

            return $everyone ? $q : $scope->constrain($q, 'users.country_id');
        };

        if ($period === 'day') {
            return $owners()
                ->where('live_times.created_at', '>=', now()->subDays(6)->startOfDay())
                ->selectRaw('DATE(live_times.created_at) as date, COUNT(DISTINCT users.id) as active_owners')
                ->groupBy('date')
                ->pluck('active_owners', 'date')
                ->map(fn ($n) => (int) $n)->all();
        }
        if ($period === 'week') {
            return $owners()
                ->where('live_times.created_at', '>=', now()->subWeeks(3)->startOfWeek(Carbon::SUNDAY))
                ->selectRaw('YEARWEEK(live_times.created_at, 0) as yw, COUNT(DISTINCT users.id) as active_owners')
                ->groupBy('yw')
                ->get()
                ->mapWithKeys(fn ($r) => [SundayWeek::keyOfYearWeek($r->yw) => (int) $r->active_owners])->all();
        }

        return $owners()
            ->where('live_times.created_at', '>=', now()->subMonths(5)->startOfMonth())
            ->selectRaw("DATE_FORMAT(live_times.created_at,'%Y-%m') as ym, COUNT(DISTINCT users.id) as active_owners")
            ->groupBy('ym')
            ->pluck('active_owners', 'ym')
            ->map(fn ($n) => (int) $n)->all();
    }

    public function hoursTotal(int $userId): float
    {
        return (float) LiveTime::query()->where('uid', $userId)->sum('hours');
    }

    public function daysOnDate(int $userId, DateTimeInterface|string $from, DateTimeInterface|string $to, string $date): int
    {
        $day = Carbon::parse($date);

        $hours = (float) LiveTime::query()
            ->where('uid', $userId)
            ->whereBetween('created_at', [$from, $to])
            ->whereBetween('created_at', [$day->copy()->startOfDay(), $day->copy()->endOfDay()])
            ->sum('hours');

        return $hours > 0 && round($hours, 2) >= round(MicDayTimer::requiredHours(), 2) ? 1 : 0;
    }

    public function hoursOnDateInWindow(int $userId, DateTimeInterface|string $from, DateTimeInterface|string $to, string $date): float
    {
        $day = Carbon::parse($date);

        return (float) LiveTime::query()->where('uid', $userId)->whereBetween('created_at', [$from, $to])
            ->whereBetween('created_at', [$day->copy()->startOfDay(), $day->copy()->endOfDay()])->sum('hours');
    }

    private function monthOfUsers(array $userIds)
    {
        return LiveTime::query()->whereIn('uid', $userIds)->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()]);
    }

    public function daysInMonthForUsers(array $userIds): int
    {
        return $this->monthOfUsers($userIds)->groupBy('uid', DB::raw('DATE(created_at)'))
            ->havingRaw('SUM(hours) >= ?', [MicDayTimer::requiredHours()])
            ->selectRaw('uid')->get()->count();
    }

    public function hoursInMonthForUsers(array $userIds): float
    {
        return (float) ($this->monthOfUsers($userIds)->sum('hours') ?? 0);
    }

    public function dailyHours(int $userId, DateTimeInterface|string $from, DateTimeInterface|string $to): array
    {
        return LiveTime::query()
            ->selectRaw('sum(hours) as hours, max(created_at) as date')
            ->where('uid', $userId)
            ->whereBetween('created_at', [$from, $to])
            ->groupBy(DB::raw('date(created_at)'))
            ->orderBy('date', 'asc')
            ->get()
            ->map(fn ($r) => ['hours' => (float) $r->hours, 'date' => (string) $r->date])
            ->values()
            ->all();
    }

    public function hoursByUserWindows(array $windows): array
    {
        if ($windows === []) {
            return [];
        }

        // ONE statement whatever the windows: each user's own bounds are picked by a CASE on his uid (all values are bindings)
        $fromCase = $toCase = 'CASE uid';
        $fromBindings = $toBindings = [];
        foreach ($windows as $userId => [$from, $to]) {
            $fromCase .= ' WHEN ? THEN ?';
            $toCase .= ' WHEN ? THEN ?';
            $fromBindings[] = (int) $userId;
            $fromBindings[] = $from instanceof DateTimeInterface ? $from->format('Y-m-d H:i:s') : (string) $from;
            $toBindings[] = (int) $userId;
            $toBindings[] = $to instanceof DateTimeInterface ? $to->format('Y-m-d H:i:s') : (string) $to;
        }
        $fromCase .= ' END';
        $toCase .= ' END';

        $out = [];
        foreach (LiveTime::query()
            ->whereIn('uid', array_map('intval', array_keys($windows)))
            ->whereRaw("created_at BETWEEN ({$fromCase}) AND ({$toCase})", array_merge($fromBindings, $toBindings))
            ->groupBy('uid')->selectRaw('uid, sum(hours) as hours')->get() as $row) {
            $out[(int) $row->uid] = (float) $row->hours;
        }

        return $out;
    }

    public function qualifiedDaysInMonth(int $userId, int $year, int $month, float $minHours, bool $strictlyMore = false): int
    {
        return LiveTime::query()
            ->where('uid', $userId)
            ->whereMonth('created_at', $month)->whereYear('created_at', $year)
            ->groupBy('uid', DB::raw('DATE(created_at)'))
            ->havingRaw('SUM(hours) ' . ($strictlyMore ? '>' : '>=') . ' ?', [$minHours])
            ->select('uid', DB::raw('COUNT(*) AS entry_count'))
            ->get()
            ->count();
    }

    public function busiestHourToday(\Closure $narrowUsers): ?array
    {
        $row = LiveTime::whereHas('user', fn ($q) => $narrowUsers($q))
            ->selectRaw("FROM_UNIXTIME(start_time, '%H') as hour, COUNT(*) as total_sessions, SUM(hours) as total_duration")
            ->whereRaw('start_time >= UNIX_TIMESTAMP(CURDATE()) AND start_time < UNIX_TIMESTAMP(CURDATE() + INTERVAL 1 DAY)')
            ->groupBy('hour')
            ->orderByDesc('total_sessions')
            ->orderBy('hour')
            ->limit(1)
            ->first();

        return $row === null ? null : ['hour' => (string) $row->hour, 'sessions' => (int) $row->total_sessions, 'duration' => (float) $row->total_duration];
    }
}
