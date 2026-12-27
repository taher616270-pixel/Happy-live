<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Services;

use App\Support\Boundaries;
use App\Admin\Support\DashboardCardScope;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Entities\AgencyTargetEarning;
use Modules\AgencyApp\Entities\UserTarget;
use Modules\AgencyApp\Entities\UserTargetEarning;

/**
 * The numbers of the dashboards' agencies cards (the agency figures, the agencies that reached their target and the achieved / not achieved
 * comparison). They were methods of the base's dashboard controllers; the provider registers them as 'dashboard.card' slots, so a server
 * without the agencies feature has neither the endpoints nor a query on `agencies`. The dashboard hands over the account's country narrowing
 * (the owner: its country filter; a region or a country: its own), this class only counts.
 */
final class AgencyDashboardCards
{
    public static function agencyTarget(Request $request, DashboardCardScope $scope): JsonResponse
    {
        $top = UserTarget::whereHas('agency', fn ($q) => $scope->constrain($q))
            ->where('agency_obtain', '>', 0)
            ->selectRaw('agency_id, COUNT(*) as total_achieved')
            ->groupBy('agency_id')
            ->orderByDesc('total_achieved')
            ->orderBy('agency_id')
            ->with('agency:id,name')
            ->take(10)
            ->get();

        return response()->json([
            'labels' => $top->map(fn ($t) => $t->agency->name ?? 'Unknown'),
            'data' => $top->pluck('total_achieved'),
        ]);
    }

    public static function comparisonAgencyTarget(Request $request, DashboardCardScope $scope): JsonResponse
    {
        $achieved = $scope->constrain(Agency::query())
            ->whereHas('userTarget', fn ($q) => $q->where('agency_obtain', '>', 0))
            ->count();

        return response()->json([
            'achieved' => $achieved,
            'notAchieved' => $scope->constrain(Agency::query())->count() - $achieved,
        ]);
    }

    public static function getStats(Request $request, DashboardCardScope $scope): JsonResponse
    {
        $agencyCount = $scope->constrain(Agency::query())->count();

        $activeAgencies = $scope->constrain(Agency::query())
            ->whereHas('agencySalaries', fn ($q) => $q->where('month', now()->month)->where('year', now()->year))
            ->count();

        // the owner's dashboard always counted from midnight with no upper bound; the region and country ones counted the one day
        $newAgenciesToday = $scope->constrain(Agency::query())->where('created_at', '>=', Boundaries::range(Boundaries::DAY)[0])
            ->when($scope->portal() !== 'admin', fn ($q) => $q->where('created_at', '<', Boundaries::range(Boundaries::DAY)[1]))
            ->count();

        $newAgenciesMonth = $scope->constrain(Agency::query())
            ->where('created_at', '>=', Boundaries::range(Boundaries::MONTH)[0])
            ->where('created_at', '<', Boundaries::range(Boundaries::MONTH)[1])
            ->count();

        $totalMembers = $scope->constrain(User::query())
            ->where('agency_id', '!=', 0)
            ->whereHas('agency', fn ($q) => $scope->constrain($q))
            ->count();
        // the owner's dashboard always showed this one rounded; the region and country ones kept the fraction
        $avgMembersPerAgency = $agencyCount > 0 ? $totalMembers / $agencyCount : 0;
        if ($scope->portal() === 'admin') {
            $avgMembersPerAgency = round($avgMembersPerAgency);
        }

        $pendingJoins = $scope->constrain(Agency::query())
            ->whereHas('joinRequests', fn ($q) => $q->where('status', 1))
            ->count();

        $diamondsAchieved = UserTargetEarning::whereHas('user', fn ($q) => $scope->constrain($q))
            ->whereHas('agency', fn ($q) => $scope->constrain($q))
            ->sum('achieved_diamond');

        $figures = [
            'agencyCount' => $agencyCount,
            'activeAgencies' => $activeAgencies,
            'newAgenciesToday' => $newAgenciesToday,
            'newAgenciesMonth' => $newAgenciesMonth,
            'totalMembers' => $totalMembers,
            'avgMembersPerAgency' => $avgMembersPerAgency,
            'pendingJoins' => $pendingJoins,
            'diamondsAchieved' => $diamondsAchieved,
        ];
        // the hosts' and the agencies' dollars and the agencies' wallets are the platform admin's: a region, country or BD portal gets the
        // counts only (owner 2026-11-05, #334), and the sums are not even read there
        if ($scope->portal() !== 'admin') {
            return response()->json($figures);
        }

        return response()->json($figures + [
            'user_target_earnings' => round((float) self::userTargetEarnings($scope)),
            'agency_target_earnings' => round((float) AgencyTargetEarning::query()
                ->whereHas('agency', fn ($q) => $scope->constrain($q))
                ->sum(DB::raw('earning_usd - cut_amount'))),
            'avgAgencyWallet' => round((float) \App\Support\FeatureCalls::call('earnings.agency_avg_wallet', 0, fn ($q) => $scope->constrain($q))),
        ]);
    }

    private static function userTargetEarnings(DashboardCardScope $scope): mixed
    {
        return UserTargetEarning::query()
            ->whereHas('user', fn ($q) => $scope->constrain($q->where('agency_id', '!=', 0))
                ->whereHas('agency', fn ($a) => $scope->constrain($a)))
            ->sum(DB::raw('earning_usd - cut_amount'));
    }
}
