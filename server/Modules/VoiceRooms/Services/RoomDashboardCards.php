<?php

namespace Modules\VoiceRooms\Services;

use App\Admin\Support\DashboardCardScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Modules\VoiceRooms\Support\SundayWeek;
use Illuminate\Support\Facades\DB;
use Modules\VoiceRooms\Entities\Room;

/**
 * The numbers of the dashboards' rooms cards (the rooms activity chart, the rooms distribution, the room stats and the most gifted
 * rooms), answered from the rooms. The provider registers them as 'dashboard.card' slots, so a server without the voice rooms has neither
 * the endpoints nor a query on `rooms`. The owner's dashboard counts every room; a region, a country (or the owner looking at one country)
 * counts the rooms whose owner lives in its countries, through the scope the dashboard hands over.
 */
final class RoomDashboardCards
{
    /** the rooms of the account's countries; $everyRoom: the owner's own dashboard counts every room, owner or not (its activity chart always did) */
    /** the busiest mic hour of today as the stats answer shows it ('0' when nobody hosted); $narrowUsers narrows the users of the sessions to the dashboard's countries */
    public static function peakHourLabel(\Closure $narrowUsers): string
    {
        $peakHours = app(\Modules\VoiceRooms\Contracts\HostingHours::class)->busiestHourToday($narrowUsers);
        if (! $peakHours) {
            return '0';
        }
        $time = \Carbon\Carbon::createFromTime($peakHours['hour']);
        $time->locale(app()->getLocale());

        return $time->isoFormat('h A') . ' • ' . $peakHours['sessions'] . ' ' . __('Users');
    }

    private static function rooms(DashboardCardScope $scope, bool $everyRoom = false)
    {
        return $everyRoom && $scope->portal() === 'admin'
            ? Room::query()
            : Room::whereHas('owner', fn ($q) => $scope->constrain($q));
    }

    public static function roomsActivity(Request $request, DashboardCardScope $scope): JsonResponse
    {
        $period = $request->get('period', 'day');
        // the owners who went live are the live feature's to count (zero without it)
        $liveOwners = fn (string $p) => app(\Modules\VoiceRooms\Contracts\HostingHours::class)->activeOwnersByPeriod($p, $scope, $scope->portal() === 'admin');

        if ($period === 'day') {
            $dates = collect(range(0, 6))
                ->map(fn ($i) => now()->subDays($i)->format('Y-m-d'))
                ->reverse()
                ->values();

            $newRoomsData = self::rooms($scope, true)
                ->where('created_at', '>=', now()->subDays(6)->startOfDay())
                ->selectRaw('DATE(created_at) as date, COUNT(*) as total')
                ->groupBy('date')
                ->pluck('total', 'date');

            $newRooms = $dates->map(fn ($d) => $newRoomsData[$d] ?? 0);

            $activeOwners = $liveOwners('day');

            $totalRooms = self::rooms($scope, true)->count();
            $inactiveRooms = $dates->map(fn ($d) => $totalRooms - ($activeOwners[$d] ?? 0));
            $labels = $dates;
        } elseif ($period === 'week') {
            $weeks = collect(range(0, 3))
                ->map(fn ($i) => SundayWeek::key(now()->subWeeks($i)))
                ->reverse()
                ->values();

            $newRoomsData = self::rooms($scope, true)
                ->where('created_at', '>=', now()->subWeeks(3)->startOfWeek(Carbon::SUNDAY))
                ->selectRaw('YEARWEEK(created_at, 0) as yw, COUNT(*) as total')
                ->groupBy('yw')
                ->get()
                ->mapWithKeys(fn ($r) => [SundayWeek::keyOfYearWeek($r->yw) => $r->total]);

            $newRooms = $weeks->map(fn ($w) => $newRoomsData[$w] ?? 0);

            $activeOwners = $liveOwners('week');

            $totalRooms = self::rooms($scope, true)->count();
            $inactiveRooms = $weeks->map(fn ($w) => $totalRooms - ($activeOwners[$w] ?? 0));
            $labels = $weeks;
        } elseif ($period === 'month') {
            $months = collect(range(0, 5))
                ->map(fn ($i) => now()->subMonths($i)->format('Y-m'))
                ->reverse()
                ->values();

            $newRoomsData = self::rooms($scope, true)
                ->where('created_at', '>=', now()->subMonths(5)->startOfMonth())
                ->selectRaw("DATE_FORMAT(created_at,'%Y-%m') as ym, COUNT(*) as total")
                ->groupBy('ym')
                ->pluck('total', 'ym');

            $newRooms = $months->map(fn ($m) => $newRoomsData[$m] ?? 0);

            $activeOwners = $liveOwners('month');

            $totalRooms = self::rooms($scope, true)->count();
            $inactiveRooms = $months->map(fn ($m) => $totalRooms - ($activeOwners[$m] ?? 0));
            $labels = $months;
        } else {
            $labels = $newRooms = $inactiveRooms = [];
        }

        return response()->json([
            'success' => true,
            'labels' => $labels,
            'newRooms' => $newRooms,
            'inactiveRooms' => $inactiveRooms,
        ]);
    }

    public static function distributionRooms(Request $request, DashboardCardScope $scope): JsonResponse
    {
        $roomsWithPk = self::rooms($scope)->has('lastPk')->count();

        $typeCounts = self::rooms($scope)
            ->where('type', 'audio')
            ->selectRaw('type, COUNT(*) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        $inactiveRooms = self::rooms($scope)->whereDoesntHave('roomVisitors')->count();

        // the rows in the order of their numbers: the rooms' own at 10, 20 and 30, and the rows other features register (`dashboard.distribution_row`: label, order?,
        // value(DashboardCardScope): int) between them; a row that fails is reported and left out, the card goes on
        $rows = [
            [10, __('Rooms with PK'), $roomsWithPk],
            [20, __('Audio Rooms'), $typeCounts['audio'] ?? 0],
            [30, __('Inactive Rooms'), $inactiveRooms],
        ];
        foreach (\App\Admin\Support\PanelSlots::all('dashboard.distribution_row') as $row) {
            if (! is_string($row['label'] ?? null) || ! is_callable($row['value'] ?? null)) {
                continue;
            }
            try {
                $rows[] = [(int) ($row['order'] ?? 100), __($row['label']), (int) ($row['value'])($scope)];
            } catch (\Throwable $e) {
                report($e);
            }
        }
        usort($rows, fn (array $a, array $b) => $a[0] <=> $b[0]);

        return response()->json([
            'labels' => array_column($rows, 1),
            'data' => array_column($rows, 2),
        ]);
    }

    public static function topRoomGifts(Request $request, DashboardCardScope $scope): JsonResponse
    {
        $topGiftedRooms = self::rooms($scope)
            ->with('owner')
            // an explicit alias: Laravel names the default one gifts_sum_giftprice (the column is camel-cased), not gifts_sum_gift_price
            ->withSum('gifts as gifts_total', 'giftPrice')
            ->orderByDesc('gifts_total')
            ->orderBy('rooms.id')
            ->take(10)
            ->get()
            ->filter(fn ($room) => $room->gifts_total > 0);

        return response()->json([
            'labels' => $topGiftedRooms->map(fn ($room) => $room->owner->name ?? 'Unknown'),
            'data' => $topGiftedRooms->pluck('gifts_total'),
        ]);
    }

    /** a link of a tile is a path inside the panel (admin_url adds the host): no scheme, no `//host`, no leading slash, no `..` anywhere, nothing but path characters; anything else is not drawn */
    private static function panelPath(mixed $href): ?string
    {
        return is_string($href) && ! str_contains($href, '..') && preg_match('~^[A-Za-z0-9_][A-Za-z0-9_\-/.?=&%\[\]]*$~D', $href) === 1 ? $href : null;
    }

    /**
     * The figures other features add to the rooms' stats card (`dashboard.room_stat`: value(DashboardCardScope): int, order?, label?, icon?, href?), keyed by their
     * name in the answer, in their order. They never take the place of the rooms' own (`audio`). The card draws one tile per figure: its `label` is a translation key (the
     * figure's own name when it gives none, read through the translation as is), `icon` a Font Awesome class, `href` a path inside the panel (a link with a scheme or a host is not drawn).
     *
     * @return list<array{key: string, order: int, value: callable, label: string, icon: string, href: ?string}>
     */
    public static function extraStats(): array
    {
        $extra = [];
        foreach (\App\Admin\Support\PanelSlots::all('dashboard.room_stat') as $key => $stat) {
            if (! is_string($key) || $key === '' || $key === 'audio' || ! is_callable($stat['value'] ?? null)) {
                continue;
            }
            $extra[] = [
                'key' => $key,
                'order' => (int) ($stat['order'] ?? 100),
                'value' => $stat['value'],
                'label' => is_string($stat['label'] ?? null) && $stat['label'] !== '' ? $stat['label'] : $key,
                'icon' => is_string($stat['icon'] ?? null) && $stat['icon'] !== '' ? $stat['icon'] : 'fa-solid fa-chart-simple',
                'href' => self::panelPath($stat['href'] ?? null),
            ];
        }
        usort($extra, fn (array $a, array $b) => $a['order'] <=> $b['order']);

        return $extra;
    }

    public static function roomStats(Request $request, DashboardCardScope $scope): JsonResponse
    {
        $roomCounts = Room::whereHas('owner.country', fn ($q) => $scope->constrain($q, 'id'))
            ->whereHas('roomVisitors')
            ->selectRaw('type, COUNT(*) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        $stats = ['audio' => $roomCounts['audio'] ?? 0];
        foreach (self::extraStats() as $stat) {
            try {
                $stats[$stat['key']] = (int) ($stat['value'])($scope);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return response()->json($stats);
    }

    /** the ten hosts (room owners) with the longest average mic session, from the mic-hours log the rooms write */
    public static function averageActiveRooms(Request $request, DashboardCardScope $scope): JsonResponse
    {
        $avgSessionRooms = $scope->constrain(
            DB::table('rooms')
                ->join('users', 'rooms.uid', '=', 'users.id')
                ->join('live_times', 'users.id', '=', 'live_times.uid'),
            'users.country_id'
        )
            ->select(
                'rooms.id',
                'users.name as room_name',
                DB::raw('AVG(
                    COALESCE(live_times.hours,
                        TIMESTAMPDIFF(SECOND, FROM_UNIXTIME(live_times.start_time), FROM_UNIXTIME(live_times.end_time)) / 3600
                    )
                ) as avg_duration')
            )
            ->groupBy('rooms.id', 'users.name')
            ->orderByDesc('avg_duration')
            ->orderBy('rooms.id')
            ->limit(10)
            ->get();

        return response()->json([
            'labels' => $avgSessionRooms->pluck('room_name'),
            'data' => $avgSessionRooms->pluck('avg_duration'),
        ]);
    }

    /** the hours of the day (or the days of the week / month) the mics were taken, by how many sessions started in each */
    public static function peakHours(Request $request, DashboardCardScope $scope): JsonResponse
    {
        $period = $request->get('period', 'day');

        $query = $scope->constrain(
            DB::table('live_times')->join('users', 'live_times.uid', '=', 'users.id'),
            'users.country_id'
        );

        if ($period === 'day') {
            $query->selectRaw("FROM_UNIXTIME(live_times.start_time, '%H') as label, COUNT(*) as total")
                ->whereRaw('live_times.start_time >= UNIX_TIMESTAMP(CURDATE()) AND live_times.start_time < UNIX_TIMESTAMP(CURDATE() + INTERVAL 1 DAY)')
                ->groupBy('label');
        } elseif ($period === 'week') {
            $query->selectRaw('DATE(FROM_UNIXTIME(live_times.start_time)) as label, COUNT(*) as total')
                ->whereRaw('live_times.start_time >= UNIX_TIMESTAMP(CURDATE() - INTERVAL (DAYOFWEEK(CURDATE()) - 1) DAY) AND live_times.start_time < UNIX_TIMESTAMP(CURDATE() + INTERVAL (8 - DAYOFWEEK(CURDATE())) DAY)')
                ->groupBy('label');
        } elseif ($period === 'month') {
            $query->selectRaw('DATE(FROM_UNIXTIME(live_times.start_time)) as label, COUNT(*) as total')
                ->whereRaw("live_times.start_time >= UNIX_TIMESTAMP(DATE_FORMAT(CURDATE(), '%Y-%m-01')) AND live_times.start_time < UNIX_TIMESTAMP(DATE_FORMAT(CURDATE(), '%Y-%m-01') + INTERVAL 1 MONTH)")
                ->groupBy('label');
        }

        $rows = $query->orderBy('label')->get();

        return response()->json([
            'success' => true,
            'labels' => $rows->pluck('label'),
            'data' => $rows->pluck('total'),
        ]);
    }

    /** the ten users with the most mic hours (at least one) */
    public static function topUsersData(Request $request, DashboardCardScope $scope): JsonResponse
    {
        $topUsers = \Modules\VoiceRooms\Entities\LiveTime::query()
            ->whereHas('user', fn ($q) => $scope->constrain($q))
            ->selectRaw('uid, SUM(hours) as total_hours')
            ->groupBy('uid')
            ->havingRaw('SUM(hours) >= 1')
            ->orderByDesc('total_hours')
            ->orderBy('uid')
            ->take(10)
            ->get();

        $labels = \App\Models\User::whereIn('id', $topUsers->pluck('uid'))->pluck('name');

        return response()->json([
            'labels' => $labels,
            'data' => $topUsers->pluck('total_hours'),
        ]);
    }

    /** the ten users with the most mic hours in the last month */
    public static function topUsersVisits(Request $request, DashboardCardScope $scope): JsonResponse
    {
        // a JOIN, not a correlated count: the log is large
        $topUsers = $scope->constrain(
            \App\Models\User::select('users.id', 'users.name', DB::raw('SUM(live_times.hours) as total_hours'))
                ->join('live_times', 'users.id', '=', 'live_times.uid'),
            'users.country_id'
        )
            ->where('live_times.start_time', '>=', now()->subMonth()->timestamp)
            ->whereNull('users.deleted_at')
            ->groupBy('users.id', 'users.name')
            ->having('total_hours', '>', 0)
            ->orderByDesc('total_hours')
            ->orderBy('users.id')
            ->take(10)
            ->get();

        return response()->json([
            'labels' => $topUsers->pluck('name'),
            'data' => $topUsers->pluck('total_hours'),
        ]);
    }
}
