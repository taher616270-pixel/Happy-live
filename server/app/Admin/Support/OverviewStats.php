<?php

declare(strict_types=1);

namespace App\Admin\Support;

use App\Models\Ban;
use App\Models\User;
use App\Support\ActiveUsers;
use App\Support\UserActivityDays;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The numbers of the Overview's base section (docs/PANEL-UI-KIT.md, design: the dashboard-stats kit): Users.
 *
 * Users: the total and the sign-ups of the last 30 days, the new users per day / week / month and the active ones (DAU / WAU / MAU) with the change
 * against the period before, who is online, the standing of the accounts, the sign-ups per day, the platforms and the app versions of the accounts
 * active in the last 30 days. The change of a period is always against the SAME length before it. A scope narrows the users (the areas of a scoped account);
 * the answer is kept five minutes per scope.
 */
final class OverviewStats
{
    public const TTL = 300;

    public const RANGES = [7, 30, 90];

    /**
     * @param  callable  $constrain  fn ($query, ?string $column = null) => $query  (the scope of the dashboard that asks)
     * @param  list<int|string>  $scopeKey  what the scope depends on (its area ids): the cache key
     */
    public static function users(callable $constrain, array $scopeKey = []): array
    {
        $figures = Cache::remember('overview.users.' . app()->getLocale() . '.' . md5(json_encode($scopeKey)), self::TTL, fn (): array => self::computeUsers($constrain));

        // who is online moves by the minute: it is counted now, never taken from the five-minute answer
        $figures['online'] = \App\Support\OnlineNow::apply($constrain(User::query()))->count();

        return $figures;
    }

    /** minutes as "2h 14m" / "19h 40m" / "3d 4h" / "45m"; null = no data */
    public static function duration(?int $minutes): ?string
    {
        if ($minutes === null) {
            return null;
        }
        if ($minutes < 60) {
            return $minutes . 'm';
        }
        if ($minutes < 1440) {
            return intdiv($minutes, 60) . 'h ' . str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT) . 'm';
        }

        return intdiv($minutes, 1440) . 'd ' . intdiv($minutes % 1440, 60) . 'h';
    }

    /** the change of a figure against the period before: whole percent (signed), null when there was nothing before to compare with */
    public static function change(int|float $now, int|float $before): ?int
    {
        if ($before <= 0) {
            return null;
        }

        return (int) round(($now - $before) / $before * 100);
    }

    // ---------------------------------------------------------------------------------------------------------------- users

    private static function computeUsers(callable $constrain): array
    {
        $users = fn () => $constrain(User::query());
        // activity is judged for everyone who was active, a deleted account included; only a scope narrows it (then to its people, deleted ones too)
        $scoped = $users()->toRawSql() !== User::query()->toRawSql();
        $everyone = fn () => $scoped ? $constrain(User::withTrashed()) : null;
        $now = now();

        $new = [];
        $active = [];
        foreach (['d' => 1, 'w' => 7, 'm' => 30] as $key => $days) {
            $from = $now->copy()->subDays($days);
            $before = $now->copy()->subDays($days * 2);
            $cur = $users()->where('created_at', '>=', $from)->count();
            $prev = $users()->where('created_at', '>=', $before)->where('created_at', '<', $from)->count();
            $new[$key] = ['value' => $cur, 'change' => self::change($cur, $prev)];

            // who is active is decided in one place (ActiveUsers); the change is against the whole period before, by the same rule
            $cur = ActiveUsers::count($key, 0, $everyone());
            $prev = ActiveUsers::count($key, 1, $everyone());
            $active[$key] = ['value' => $cur, 'change' => self::change($cur, $prev)];
        }

        $total = $users()->count();
        $banned = (int) Ban::query()->active()->whereIn('user_id', $users()->select('id'))->distinct()->count('user_id');
        $bannedThisMonth = (int) Ban::query()->whereIn('user_id', $users()->select('id'))->where('created_at', '>=', \App\Support\Boundaries::range('month', $now)[0])->distinct()->count('user_id');

        $perDay = $users()->where('created_at', '>=', \App\Support\Boundaries::range('day', $now->copy()->subDays(29))[0])
            ->selectRaw('DATE(created_at) as day, COUNT(*) as n')->groupBy('day')->pluck('n', 'day')->all();
        $signups = ['labels' => [], 'data' => []];
        for ($i = 29; $i >= 0; $i--) {
            $day = $now->copy()->subDays($i);
            $signups['labels'][] = $day->translatedFormat('M j');
            $signups['data'][] = (int) ($perDay[\App\Support\Boundaries::today($day)] ?? 0);
        }

        // who was active in the last 30 days: the platform and the build of each one are those of his latest day
        $latest = ActiveUsers::within($now->copy()->subDays(29), $now, $everyone())
            ->whereRaw('day = (SELECT MAX(b.day) FROM user_activity_days b WHERE b.user_id = user_activity_days.user_id)');
        $platforms = [];
        $versionRows = [];
        foreach ($latest->selectRaw('platform, app_version, COUNT(*) as n')->groupBy('platform', 'app_version')->get() as $row) {
            $label = UserActivityDays::PLATFORMS[$row->platform] ?? 'Other';
            $platforms[$label] = ($platforms[$label] ?? 0) + (int) $row->n;
            $versionRows[] = (object) ['platform' => $label, 'version' => (int) $row->app_version, 'n' => (int) $row->n];
        }
        arsort($platforms);
        usort($versionRows, fn ($x, $y) => $y->n <=> $x->n);
        $versions = collect($versionRows);

        return [
            'total' => $total,
            'new30' => $new['m']['value'],
            'new' => $new,
            'active' => $active,
            'online' => \App\Support\OnlineNow::apply($users())->count(),
            'accounts' => [
                'active' => max(0, $total - $banned),
                'banned' => $banned,
                'bannedThisMonth' => $bannedThisMonth,
                'bannedShare' => $total > 0 ? round($banned / $total * 100, 1) : 0.0,
                'deleted' => $constrain(User::onlyTrashed())->count(),
            ],
            'signups' => $signups,
            'platforms' => self::share($platforms),
            'versions' => self::versions($versions),
        ];
    }

    /** @param array<string,int> $counts @return list<array{label:string,value:int,share:int}> */
    private static function share(array $counts): array
    {
        $sum = array_sum($counts);

        return array_values(array_map(fn ($label, $n) => ['label' => (string) $label, 'value' => (int) $n, 'share' => $sum > 0 ? (int) round($n / $sum * 100) : 0], array_keys($counts), $counts));
    }

    /** the five most used versions, the rest as one "older" row @return list<array{label:string,value:int,share:int,other:bool}> */
    private static function versions($rows): array
    {
        $sum = (int) $rows->sum('n');
        $top = $rows->take(5);
        $list = $top->map(fn ($r) => ['label' => $r->platform . ' ' . $r->version, 'value' => (int) $r->n, 'share' => $sum > 0 ? (int) round($r->n / $sum * 100) : 0, 'other' => false])->all();
        $rest = $sum - (int) $top->sum('n');
        if ($rest > 0) {
            $list[] = ['label' => '', 'value' => $rest, 'share' => (int) round($rest / $sum * 100), 'other' => true];
        }

        return $list;
    }
}
