<?php

namespace Modules\Events\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What a user recharged inside a window, in real money: the charges made to him by a payment gateway, a charge agent or the admin, plus the
 * coin logs that paid out (status 1). Not the coins he converted from his own earnings. The one sum the charge tiers (the page, the API and
 * the claim) stand on, so they never disagree.
 */
final class RechargeTotals
{
    /** the `charges.charger_type` values of an earnings-to-coins conversion (ChargeRepoService, CoinMovement) */
    private const EARNINGS_CONVERSIONS = ['user', 'host_agency', 'bd'];

    public function between(int $userId, string $fromDate, string $tillDate): int
    {
        $charges = (int) DB::table('charges')
            ->where('user_id', $userId)
            ->where('user_type', 'user')
            // real money only (owner, 2026-11-13): the payment gateways, a charge agent and the admin. Earnings turned into coins are not a recharge,
            // whoever turns them: a user or a host (charger_type 'user', to himself or to another), an agency ('host_agency') or a BD ('bd')
            ->where(fn ($q) => $q->whereNull('charger_type')->orWhereNotIn('charger_type', self::EARNINGS_CONVERSIONS))
            ->whereBetween('created_at', [$fromDate . ' 00:00:00', $tillDate . ' 23:59:59'])
            ->sum('amount');

        $coinLogs = (int) DB::table('coin_logs')
            ->where('user_id', $userId)
            ->where('user_type', User::class)
            ->where('status', 1)
            // a store test purchase (a Google Play license tester; payment_gateways marks it is_test) paid nothing: it is not a recharge
            ->when(\App\Support\SchemaProbe::hasColumn('coin_logs', 'is_test'), fn ($q) => $q->where('is_test', 0))
            ->whereBetween('created_at', [$fromDate . ' 00:00:00', $tillDate . ' 23:59:59'])
            ->sum('obtained_coins');

        return $charges + $coinLogs;
    }
}
