<?php

namespace Modules\GamesUtd\Services;

use App\Admin\Support\DashboardCardScope;
use App\Helpers\Common;
use App\Support\StrictId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** The numbers of the dashboard's "Game" tab, registered as 'dashboard.card' slots. Owner dashboard only. */
final class GamesDashboardCards
{
    /** The area scope, optionally narrowed by ?country_id=. An empty array means all countries. */
    private static function countryScope(Request $request): array
    {
        $raw = $request->get('country_id');
        $scope = Common::filteredAreaIds();
        if (StrictId::isNone($raw)) {
            return $scope;
        }
        // Only a plain positive integer narrows the scope; "5abc", "34.9" and arrays are refused.
        $requested = StrictId::parse($raw);
        if ($requested === null) {
            return [0];
        }
        return (empty($scope) || in_array($requested, $scope, true)) ? [$requested] : [0];
    }

    public static function summary(Request $request, DashboardCardScope $scope): JsonResponse
    {
        $countryID = self::countryScope($request);
        $cacheKey = 'game_tab:summary:' . md5(json_encode($countryID));

        $data = Cache::remember($cacheKey, 120, function () use ($countryID) {
            // All-time totals, from the daily aggregate.
            $total = DB::table('coin_game_users_daily_aggregated')
                ->when($countryID, function ($q) use ($countryID) {
                    $q->whereExists(fn ($users) => $users->select(DB::raw(1))->from('users')
                        ->whereColumn('users.id', 'coin_game_users_daily_aggregated.user_id')
                        ->whereNull('users.deleted_at')
                        ->whereIn('users.country_id', $countryID));
                })
                ->selectRaw("
                    SUM(total_played) as total_played,
                    SUM(total_loss)   as total_loss,
                    SUM(total_win)    as total_win,
                    SUM(total_loss - total_win) as app_profit
                ")
                ->first();

            // Today, from the live table only (archived daily at 07:00). total_played is SUM(coins) over both types,
            // as in the aggregate.
            $today = DB::table('coin_game_users as cgu')
                ->leftJoin('users as u', 'u.id', '=', 'cgu.user_id')
                ->whereDate('cgu.created_at', today())
                ->when($countryID, fn ($q) => $q->whereIn('u.country_id', $countryID))
                ->selectRaw("
                    COALESCE(SUM(cgu.coins), 0) as total_played,
                    COALESCE(SUM(CASE WHEN cgu.type = 0 THEN cgu.coins ELSE 0 END), 0) as total_loss,
                    COALESCE(SUM(CASE WHEN cgu.type = 1 THEN cgu.coins ELSE 0 END), 0) as total_win,
                    COALESCE(SUM(CASE WHEN cgu.type = 0 THEN cgu.coins ELSE 0 END)
                           - SUM(CASE WHEN cgu.type = 1 THEN cgu.coins ELSE 0 END), 0) as app_profit,
                    COUNT(DISTINCT cgu.user_id) as active_players
                ")
                ->first();

            return [
                // Kept at the top level for the page's #appProfit.
                'app_profit'   => (int) ($total->app_profit ?? 0),
                'total'        => [
                    'total_played' => (int) ($total->total_played ?? 0),
                    'total_loss'   => (int) ($total->total_loss ?? 0),
                    'total_win'    => (int) ($total->total_win ?? 0),
                    'app_profit'   => (int) ($total->app_profit ?? 0),
                ],
                'today'        => [
                    'total_played'   => (int) ($today->total_played ?? 0),
                    'total_loss'     => (int) ($today->total_loss ?? 0),
                    'total_win'      => (int) ($today->total_win ?? 0),
                    'app_profit'     => (int) ($today->app_profit ?? 0),
                    'active_players' => (int) ($today->active_players ?? 0),
                ],
            ];
        });

        return response()->json($data);
    }

    /**
     * The most played games: today from the live table, all-time from the daily aggregate. game_id may hold
     * all_games.id OR all_games.custom_id, so both are joined.
     */
    public static function topGames(Request $request, DashboardCardScope $scope): JsonResponse
    {
        $countryID = self::countryScope($request);
        $cacheKey = 'game_tab:top_games:' . md5(json_encode($countryID));

        $data = Cache::remember($cacheKey, 300, function () use ($countryID) {
            $today = DB::table('coin_game_users as cgu')
                ->leftJoin('users as u', 'u.id', '=', 'cgu.user_id')
                ->leftJoin('all_games as g', 'g.id', '=', 'cgu.game_id')
                ->leftJoin('all_games as cg', 'cg.custom_id', '=', 'cgu.game_id')
                ->whereDate('cgu.created_at', today())
                ->whereNotNull('cgu.game_id')
                ->when($countryID, fn ($q) => $q->whereIn('u.country_id', $countryID))
                ->selectRaw("
                    cgu.game_id,
                    COALESCE(g.name, cg.name)   as game_name,
                    COALESCE(g.image, cg.image) as game_image,
                    SUM(cgu.coins) as total_played
                ")
                ->groupBy('cgu.game_id', 'g.name', 'cg.name', 'g.image', 'cg.image')
                ->orderByDesc('total_played')
                ->limit(10)
                ->get();

            $total = DB::table('coin_game_users_daily_aggregated as d')
                ->leftJoin('users as u', 'u.id', '=', 'd.user_id')
                ->leftJoin('all_games as g', 'g.id', '=', 'd.game_id')
                ->leftJoin('all_games as cg', 'cg.custom_id', '=', 'd.game_id')
                ->when($countryID, fn ($q) => $q->whereIn('u.country_id', $countryID))
                ->selectRaw("
                    d.game_id,
                    COALESCE(g.name, cg.name)   as game_name,
                    COALESCE(g.image, cg.image) as game_image,
                    SUM(d.total_played) as total_played
                ")
                ->groupBy('d.game_id', 'g.name', 'cg.name', 'g.image', 'cg.image')
                ->orderByDesc('total_played')
                ->limit(10)
                ->get();

            $map = function ($row) {
                return [
                    'game_id'      => $row->game_id,
                    'game_name'    => $row->game_name ?: ('#' . $row->game_id),
                    'game_image'   => getImagePath($row->game_image) ?: asset('images/businessman-icon.jpg'),
                    'total_played' => (int) $row->total_played,
                ];
            };

            return [
                'today' => $today->map($map)->values(),
                'total' => $total->map($map)->values(),
            ];
        });

        return response()->json($data);
    }

    /** The top users by coins played today, from the live table. */
    public static function topUsers(Request $request, DashboardCardScope $scope): JsonResponse
    {
        $countryID = self::countryScope($request);
        $cacheKey = 'game_tab:top_users:' . md5(json_encode($countryID));

        $data = Cache::remember($cacheKey, 300, function () use ($countryID) {
            return DB::table('coin_game_users as cgu')
                ->leftJoin('users as u', 'u.id', '=', 'cgu.user_id')
                ->leftJoin('profiles as p', 'p.user_id', '=', 'u.id')
                ->whereDate('cgu.created_at', today())
                ->whereNotNull('cgu.user_id')
                ->where('cgu.user_id', '!=', 0)
                ->when($countryID, fn ($q) => $q->whereIn('u.country_id', $countryID))
                ->selectRaw("
                    cgu.user_id,
                    u.name,
                    u.uid,
                    p.avatar,
                    SUM(cgu.coins) as total_played
                ")
                ->groupBy('cgu.user_id', 'u.name', 'u.uid', 'p.avatar')
                ->orderByDesc('total_played')
                ->limit(10)
                ->get()
                ->map(function ($row) {
                    return [
                        'user_id'      => $row->user_id,
                        'name'         => $row->name ?: ('#' . $row->user_id),
                        'avatar_url'   => $row->avatar ? getImagePath($row->avatar) : asset('images/businessman-icon.jpg'),
                        'total_played' => (int) $row->total_played,
                    ];
                })
                ->values();
        });

        return response()->json($data);
    }
}
