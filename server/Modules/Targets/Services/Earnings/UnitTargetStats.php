<?php

namespace Modules\Targets\Services\Earnings;

use Modules\Targets\Entities\UnitTargetPolicy;
use App\Models\User;
use Modules\AgencyApp\Support\TargetPeriod;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * What a host earned under the unit system today, this week and this month -
 * the host-center card that replaces the tier ladder while the app runs on
 * units (statistics only: the dollars reach him at once).
 *
 * READ-ONLY, BY CONSTRUCTION. Every figure is a sum over rows the engine has
 * already written; nothing here prices, pays or re-derives a unit. The wallet
 * was credited the instant each unit completed (UnitTargetLedger), so these
 * are statistics about money that has already moved.
 *
 *   diamonds  unit_target_diamond_offsets - the diamonds the unit counter
 *             COUNTED in the window, dated by the gift, whether or not they
 *             have completed a unit yet. That answers "how much did I achieve".
 *   units /   unit_target_payouts - the units COMPLETED in the window (dated
 *   dollars   by completion), net of any reversed since, at the host's own
 *             per-unit amount snapshotted on each payout.
 *
 * THE HOST'S OWN FIGURES, ACROSS EVERY AGENCY. The unit counter is per host
 * for life and moves with him, and every unit paid his wallet whichever agency
 * he was in, so no agency filter is applied to either table.
 *
 * THE WINDOWS ARE THE CALENDAR'S, not the agency's configured target period:
 * the card always shows all three, whatever AgencyTargetPeriod says.
 * TargetPeriod::bounds() is the one definition of a day / week / month the
 * rest of the target code uses (APP_TIMEZONE; the week is Sunday to Saturday).
 */
final class UnitTargetStats
{
    public const WINDOWS = [
        'today' => TargetPeriod::DAILY,
        'week' => TargetPeriod::WEEKLY,
        'month' => TargetPeriod::MONTHLY,
    ];

    /**
     * The `unit_target` block of the host-center report.
     *
     * @return array{unit_diamonds:int, host_amount_per_unit:string, stats:array<string, array{diamonds:int, units:int, dollars:string, start:string, end:string}>}
     */
    public function forHost(User $user, ?CarbonInterface $at = null): array
    {
        $at = $at ? Carbon::instance($at->toDateTime()) : Carbon::now();

        $bounds = [];
        foreach (self::WINDOWS as $key => $type) {
            $bounds[$key] = TargetPeriod::bounds($type, $at);
        }

        $from = min(array_map(fn (array $b) => $b[0], $bounds));
        $to = max(array_map(fn (array $b) => $b[1], $bounds));

        $diamonds = $this->countedDiamonds((int) $user->id, $bounds, $from, $to);
        $paid = $this->completedUnits((int) $user->id, $bounds, $from, $to);

        $stats = [];
        foreach ($bounds as $key => [$start, $end]) {
            $stats[$key] = [
                'diamonds' => (int) $diamonds->{"d_{$key}"},
                'units' => (int) $paid->{"u_{$key}"},
                // DECIMAL(20,4) x integer: the database returns it at scale 4.
                'dollars' => (string) $paid->{"usd_{$key}"},
                'start' => $start->toIso8601String(),
                'end' => $end->toIso8601String(),
            ];
        }

        $policy = UnitTargetPolicy::inForceAt($at);

        return [
            'unit_diamonds' => $policy ? (int) $policy->unit_diamonds : 0,
            'host_amount_per_unit' => $this->hostAmountPerUnit($policy),
            'stats' => $stats,
        ];
    }

    /**
     * What the version in force pays the host for ONE unit, read as the engine pays it (UnitTargetSalaryRows::perUnitAmounts): its
     * stored unit_amount, and nothing for a version without amounts, which pays nothing. Never priced from the coin's price of today:
     * a version keeps paying the amount it was saved with until a new one is saved.
     */
    private function hostAmountPerUnit(?UnitTargetPolicy $policy): string
    {
        $scale = UnitTargetPolicy::AMOUNT_SCALE;

        if ($policy === null || ! $policy->pricesUnits()) {
            return bcadd('0', '0', $scale);
        }

        return bcadd((string) $policy->unit_amount, '0', $scale);
    }

    /** One grouped read for all three windows, day-grained like the table. */
    private function countedDiamonds(int $userId, array $bounds, Carbon $from, Carbon $to): object
    {
        $select = [];
        $bindings = [];
        foreach ($bounds as $key => [$start, $end]) {
            $select[] = "COALESCE(SUM(CASE WHEN offset_date BETWEEN ? AND ? THEN diamonds ELSE 0 END), 0) AS d_{$key}";
            array_push($bindings, $start->toDateString(), $end->toDateString());
        }

        return DB::table('unit_target_diamond_offsets')
            ->selectRaw(implode(', ', $select), $bindings)
            ->where('user_id', $userId)
            ->whereBetween('offset_date', [$from->toDateString(), $to->toDateString()])
            ->first();
    }

    /** One grouped read for all three windows, to the second. */
    private function completedUnits(int $userId, array $bounds, Carbon $from, Carbon $to): object
    {
        $live = 'CAST(units_count AS SIGNED) - CAST(reversed_units AS SIGNED)';

        $select = [];
        $bindings = [];
        foreach ($bounds as $key => [$start, $end]) {
            $in = 'created_at BETWEEN ? AND ?';
            $select[] = "COALESCE(SUM(CASE WHEN {$in} THEN {$live} ELSE 0 END), 0) AS u_{$key}";
            $select[] = "COALESCE(SUM(CASE WHEN {$in} THEN ({$live}) * unit_amount ELSE 0 END), 0) AS usd_{$key}";
            $window = [$start->toDateTimeString(), $end->toDateTimeString()];
            array_push($bindings, ...$window, ...$window);
        }

        return DB::table('unit_target_payouts')
            ->selectRaw(implode(', ', $select), $bindings)
            ->where('user_id', $userId)
            ->whereBetween('created_at', [$from->toDateTimeString(), $to->toDateTimeString()])
            ->first();
    }
}
