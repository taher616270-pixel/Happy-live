<?php

namespace App\Admin\Controllers\Concerns;

use App\Models\User;
use Carbon\Carbon;
use Encore\Admin\Layout\Content;
use Encore\Admin\Layout\Row;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The dashboard data endpoints shared by the scoped portals (the portals registered with `tenant => true`, see docs/MODULES.md).
 *
 * Two kinds of screen use this trait: the scoped portals' homes and the
 * admin's single-area statistics page. What legitimately differs:
 *
 *  - the areas every query is narrowed to are NOT a per-portal seam: the trait's
 *    constrainAreaScope($query, $column) delegates to statsScope(), which is the
 *    signed-in account's PortalScope (the areas that account owns, and
 *    nothing - never the area column 0 / NULL rows - for an account that reaches no
 *    area) unless the host pins one area (a pinned scope). The cache
 *    key's scope (dashboardScopeBase()) is the same area list.
 *  - ownerParentIds(): the set of parent ids this manager may see. The class
 *    answers it from its portalKey: a root account (and its sub accounts) counts the BDs of
 *    its tree root; an account above several root accounts counts those of the accounts under its own root
 *    (PortalScope::rootChildIds()), because it can sit above several
 *    accounts, each owning its own BDs. This is a real difference in the
 *    account hierarchy.
 *
 * The platform's app_profit and any feature's own numbers are not served here: a scoped portal sees
 * only what its scope narrows, and the owner is the only audience for app_profit. index() also tells the shared
 * admin.dashboard.chart view to skip the platform-profit tabs/cards entirely
 * (showPlatformProfit => false) so a stale URL hash can't reopen a tab whose data
 * source is not served here.
 */
trait HomePortalTrait
{
    // Cache + bundle, shared with the owner dashboard. The host names its portal.
    use CachesDashboardEndpoints;
    use PortalScopedReads;

    /**
     * The scope every figure is narrowed by: the signed-in portal account's (the areas it owns). The admin's
     * per-area statistics page overrides it with the ONE area the page is about; the rest of the body is the same.
     */
    protected function statsScope(): object
    {
        return \App\Support\Scope\PortalScope::current();
    }

    protected function constrainAreaScope($query, ?string $column = null)
    {
        return $this->statsScope()->constrain($query, $column);
    }

    /** What a scoped portal's numbers depend on: the areas the account may see. */
    protected function dashboardScopeBase(): array
    {
        return [$this->statsScope()->areaIds()];
    }

    /** A feature's card may also depend on the parent ids this account owns (DashboardCardScope::ownerParentIds), so the cache key carries them. */
    protected function dashboardScopeExtra(string $method): array
    {
        if (! isset($this->dashboardCards()[$method])) {
            return [];
        }

        // asked once per bundled part: remembered for the bundle (ScopeMemo is empty outside one), whose account it is is in the key
        $account = (int) (\Encore\Admin\Facades\Admin::user()?->id ?? 0);

        return [\App\Support\Scope\ScopeMemo::get('owner_parent_ids:' . static::class . ':' . $account, fn () => $this->ownerParentIds())];
    }

    public function index(Content $content)
    {
        $content->title(__('Home'))->description(__('General Statistics'));

        $earningsCard = $this->earningsCard();
        if ($earningsCard !== null) {
            $content->row($earningsCard);
        }

        return parent::index(
            $content->row(function (Row $row) {
                $row->column(12, $this->dashboardChart());
            })
        );
    }

    /** the dashboard of this portal: its tabs and cards are the ones that name it in their `portals` (dashboardPortal()), not the first segment of the URL */
    protected function dashboardChart(): \Illuminate\Contracts\View\View
    {
        return view('admin.dashboard.chart', ['showPlatformProfit' => false, 'statsBase' => $this->dashboardBundleBase(request()), 'dashboardPortal' => $this->dashboardPortal()]);
    }

    /**
     * Rendered above the statistics, or null for a portal whose home has no such card.
     * Only a portal whose feature supplies one shows it: the earnings figure itself comes from
     * the feature's summary, never recomputed here.
     */
    protected function earningsCard(): ?string
    {
        return null;
    }

    /** The Users section of the Overview (App\Admin\Support\OverviewStats::users): one answer for the whole section, in this dashboard's scope. */
    public function getOverviewUsers(Request $request): JsonResponse
    {
        return response()->json(\App\Admin\Support\OverviewStats::users(
            fn ($query, ?string $column = null) => $this->constrainAreaScope($query, $column),
            $this->statsScope()->areaIds()
        ));
    }

    public function onlineStats(): JsonResponse
    {
        $online  = \App\Support\OnlineNow::apply($this->constrainAreaScope(User::query()))->count();
        $offline = $this->constrainAreaScope(User::query())->count() - $online;

        return response()->json(data: [
            'online'  => $online,
            'offline' => $offline,
        ]);
    }

    protected function comparisonUserSignUp(): JsonResponse
    {
        $currMonth = now()->month;
        $prevMonth = now()->subMonth()->month;

        $signups = $this->constrainAreaScope(User::query())
            ->selectRaw("
                YEAR(created_at) as year,
                MONTH(created_at) as month,
                FLOOR((DAY(created_at)-1)/7)+1 as week_of_month,
                COUNT(*) as total
            ")
            ->whereIn(DB::raw('MONTH(created_at)'), [$currMonth, $prevMonth])
            ->groupBy('year', 'month', 'week_of_month')
            ->orderBy('year')
            ->orderBy('month')
            ->orderBy('week_of_month')
            ->get();

        $labels = ['Week 1', 'Week 2', 'Week 3', 'Week 4'];

        $dataCurrent = [];
        $dataPrevious = [];

        foreach (range(1, 4) as $week) {
            $dataCurrent[]  = $signups->where('month', $currMonth)->where('week_of_month', $week)->sum('total');
            $dataPrevious[] = $signups->where('month', $prevMonth)->where('week_of_month', $week)->sum('total');
        }

        $currMonthName = Carbon::create()->month($currMonth)->translatedFormat('F');
        $prevMonthName = Carbon::create()->month($prevMonth)->translatedFormat('F');

        return response()->json([
            'labels'       => $labels,
            'dataCurrent'  => $dataCurrent,
            'dataPrevious' => $dataPrevious,
            'currentMonth'  => $currMonthName,
            'previousMonth' => $prevMonthName,
        ]);
    }

    public function getStatsData(Request $request): JsonResponse
    {
        try {
            $userBaseQuery = $this->constrainAreaScope(User::query());

            $stats = [
                'usersCount' => (clone $userBaseQuery)->count(),
                'newSignUpsToday' => (clone $userBaseQuery)->where('created_at', '>=', today())->where('created_at', '<', today()->addDay())->count(),
                'newSignUpsThisWeek' => (clone $userBaseQuery)->whereBetween('created_at', [now()->startOfWeek(\App\helper\TimeHelper::startOfWeekConst()), now()->endOfWeek(\App\helper\TimeHelper::endOfWeekConst())])->count(),
                'newSignUpsThisMonth' => (clone $userBaseQuery)->where('created_at', '>=', now()->startOfMonth())->where('created_at', '<', now()->startOfMonth()->addMonth())->count(),
                'onlineUser' => \App\Support\OnlineNow::apply(clone $userBaseQuery)->count(),
            ];

            foreach (\App\Admin\Support\PanelSlots::all('dashboard.stat') as $name => $stat) {
                $stats[$name] = $stat['value'](fn ($q) => $this->constrainAreaScope($q));
            }

            return response()->json([
                'success' => true,
                'data' => $stats
            ]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('dashboard stats data failed', ['where' => basename($e->getFile()) . ':' . $e->getLine()] + \App\Support\FailureForLog::of($e));
            return response()->json([
                'success' => false,
                'message' => __('Error fetching statistics data')
            ], 500);
        }
    }





    // constrainAreaScope(): PortalScopedReads.

    abstract protected function ownerParentIds(): array;
}
