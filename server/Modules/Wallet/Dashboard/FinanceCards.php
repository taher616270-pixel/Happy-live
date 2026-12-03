<?php

declare(strict_types=1);

namespace Modules\Wallet\Dashboard;

use App\Admin\Support\DashboardCardScope;
use App\Helpers\Common;
use App\Admin\Support\PanelSlots;
use Modules\Wallet\Entities\Charge;
use App\Models\User;
use App\Support\FeatureCalls;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The data of the finance section of the dashboards (admin, country page, region, country), each answered as a 'dashboard.card':
 * the four money cards, the latest payments / withdrawals / biggest payers, the charge revenue chart and the latest wallet rows.
 * The coin purchases and the charges are the wallet's own tables; the targets total and the value of the gifts are asked of the
 * features that own them and are 0 without them.
 */
final class FinanceCards
{
    public const ACTION = 'financeCards';
    public const TABLES = 'financeTables';
    public const CHART = 'financeChartIndex';
    public const WALLET_LOGS = 'ajaxWalletLogs';

    /**
     * Narrows a query on a user to the account's countries; null = no narrowing. The owner's own dashboard counts every row (a charge
     * of a deleted user too) while its country filter is empty; a region, a country and the owner looking at one country count the
     * rows of an existing user of their countries.
     */
    private static function userScope(DashboardCardScope $scope): ?Closure
    {
        if ($scope->portal() === 'admin' && Common::filteredAreaIds() === []) {
            return null;
        }

        return fn ($q) => $scope->constrain($q);
    }

    private static function ofUsers($query, ?Closure $user)
    {
        return $user === null ? $query : $query->whereHas('user', $user);
    }

    private static function avatar(?User $user): string
    {
        $default = asset('images/businessman-icon.jpg');
        $path = \App\Support\Avatar::of($user);
        $url = $path ? getImagePath($path) : $default;

        return isImageExists($url) ? $url : $default;
    }

    public static function handle(Request $request, DashboardCardScope $scope): JsonResponse
    {
        $from = $request->query('from') ? Carbon::parse($request->query('from'))->startOfDay() : now()->startOfDay();
        $to = $request->query('to') ? Carbon::parse($request->query('to'))->endOfDay() : now()->endOfDay();
        $user = self::userScope($scope);

        $targets = FeatureCalls::call('earnings.target_totals', ['pending' => 0, 'agency' => 0, 'user' => 0], $from, $to, fn ($q) => $scope->constrain($q));
        $totalTargets = ($targets['pending'] ?? 0) + ($targets['agency'] ?? 0) + ($targets['user'] ?? 0);

        $totalCharges = self::ofUsers(Charge::query(), $user)
            ->where('created_at', '>=', $from)
            ->where('created_at', '<=', $to)
            ->sum('usd');

        // the coin purchases are the payment gateways' (asked, not read): a server without them has no payments
        $totalPayments = FeatureCalls::call('payments.purchased_coins_total', 0, $from, $to, $user);

        return response()->json([
            'total_balance' => $totalTargets,
            'pending_balance' => $totalCharges,
            'available_balance' => $totalPayments,
        ] + self::computedStats($request, $scope));
    }

    /**
     * The numbers of the cards other features add to the first row with a `compute` closure in their 'finance.stat' slot
     * (closure(Request, DashboardCardScope): int|float, keyed by the stat's `key`, default its id): one answer, no route of their own.
     *
     * @return array<string,int|float>
     */
    private static function computedStats(Request $request, DashboardCardScope $scope): array
    {
        $out = [];
        foreach (PanelSlots::all('finance.stat') as $id => $stat) {
            if (isset($stat['compute']) && (! isset($stat['visible']) || ($stat['visible'])())) {
                $out[$stat['key'] ?? $id] = ($stat['compute'])($request, $scope);
            }
        }

        return $out;
    }

    /** GET dashboard/finance/tables: the latest payments, the latest withdrawals and the five biggest payers */
    public static function tables(Request $request, DashboardCardScope $scope): JsonResponse
    {
        $user = self::userScope($scope);

        // the latest paid coin purchases are the payment gateways' (plain arrays); none without them
        $payments = collect(FeatureCalls::call('payments.recent_purchases', [], $user, 6));

        // the withdrawals are the users' wallet feature's rows: none without it
        $withdrawals = collect(FeatureCalls::call('wallet.recent_logs', [], ['subtract'], $user, 8))
            ->map(fn ($w) => [
                'id' => $w->id,
                'user_name' => $w->user->name ?? '',
                'uid' => $w->user->uid ?? '',
                'user_id' => $w->user_id,
                'img' => self::avatar($w->user),
                'amount' => $w->amount,
                'type' => $w->type,
                'date' => $w->created_at->format('Y-m-d'),
            ]);

        $payers = DB::table('charges');
        if ($user !== null) {
            $payers->join('users', 'charges.user_id', '=', 'users.id');
            $scope->constrain($payers, 'users.country_id');
        }
        $topUsers = $payers
            ->where('charges.user_type', 'user')
            ->select('charges.user_id', DB::raw('SUM(charges.usd) as total_usd'), DB::raw('MAX(charges.created_at) as last_charge'))
            ->groupBy('charges.user_id')
            ->orderByDesc('total_usd')
            ->orderByDesc('charges.user_id')   // equal totals: the newer payer (higher user id) first, the same on every path
            ->limit(5)
            ->get();

        $usersMap = User::whereIn('id', $topUsers->pluck('user_id'))->with('profile')->get()->keyBy('id');

        return response()->json([
            'payments' => $payments,
            'withdrawals' => $withdrawals,
            'topUsers' => $topUsers->map(function ($u) use ($usersMap) {
                $payer = $usersMap->get($u->user_id);

                return [
                    'id' => $u->user_id,
                    'name' => $payer->name ?? __('Unknown'),
                    'uid' => $payer->uid ?? __('Unknown'),
                    'avatar' => self::avatar($payer),
                    'total_usd' => $u->total_usd,
                    'last_charge' => $u->last_charge,
                ];
            }),
        ]);
    }

    /** GET dashboard/finance/chart: the charge revenue per day */
    public static function chart(Request $request, DashboardCardScope $scope): JsonResponse
    {
        $days = (int) $request->query('days', 7);

        $to = $request->filled('to') ? Carbon::parse($request->query('to'))->endOfDay() : now()->endOfDay();
        $from = $request->filled('from') ? Carbon::parse($request->query('from'))->startOfDay() : $to->copy()->subDays($days - 1)->startOfDay();

        $values = array_fill_keys(
            array_map(fn ($d) => $d->format('Y-m-d'), iterator_to_array(CarbonPeriod::create($from, $to))),
            0
        );

        $charges = self::ofUsers(Charge::query(), self::userScope($scope))
            ->selectRaw('DATE(created_at) as date, SUM(usd) as total')
            ->whereBetween('created_at', [$from, $to])
            ->groupByRaw('DATE(created_at)')
            ->orderBy('date')
            ->pluck('total', 'date')
            ->toArray();

        foreach ($charges as $date => $total) {
            $values[$date] = (float) $total;
        }

        return response()->json([
            'labels' => array_map(fn ($d) => Carbon::parse($d)->format($days === 7 ? 'D' : 'd M'), array_keys($values)),
            'values' => array_values($values),
        ]);
    }

    /** GET dashboard/wallet-logs/ajax: the latest rows of the users' wallets */
    public static function walletLogs(Request $request, DashboardCardScope $scope): JsonResponse
    {
        $logs = collect(FeatureCalls::call('wallet.recent_logs', [], ['add', 'cut'], self::userScope($scope), 8));

        return response()->json([
            'data' => $logs->map(fn ($log) => [
                'id' => $log->id,
                'user_name' => $log->user ? $log->user->name : '-',
                'user_id' => $log->user ? $log->user->id : '-',
                'user_uid' => $log->user ? $log->user->uid : '-',
                'img' => self::avatar($log->user),
                'amount' => $log->amount,
                'operation' => $log->operation,
                'type' => $log->type,
                'before_amount' => $log->before_amount,
                'after_amount' => $log->after_amount,
                'created_at' => $log->created_at->format('Y-m-d H:i'),
            ]),
        ]);
    }
}
