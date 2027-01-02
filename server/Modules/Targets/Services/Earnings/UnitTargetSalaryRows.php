<?php

namespace Modules\Targets\Services\Earnings;

use App\Support\Boundaries;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\Targets\Entities\UnitTargetPolicy;

/**
 * The unit system's salary rows: one open row per host, agency and month (period_type 'unit'), and what one unit pays each party.
 * Writing the row is what pays: UserEarningsObserver credits the wallets from the change of its amounts.
 */
final class UnitTargetSalaryRows
{
    /**
     * The host's open unit salary row for the month $at falls in, with the
     * deltas applied and saved - which is what pays (or reverses) the money.
     *
     * $salaryRowId names the exact row a reversal must touch: the one the
     * payout was written to, which is not necessarily this month's.
     */
    public function apply(
        int $userId,
        int $agencyId,
        CarbonInterface $at,
        string $hostDelta,
        string $agencyDelta,
        string $bdDelta,
        string $appDelta,
        int $unitsDelta,
        int $diamondsDelta,
        int $unitDiamonds,
        ?int $remainderAfter,
        ?int $salaryRowId,
        ?string $bdEventKey = null
    ): UserTargetEarning {
        $scale = UnitTargetPolicy::AMOUNT_SCALE;
        $periodStart = Boundaries::range(Boundaries::MONTH, $at)[0];
        $periodEnd = Boundaries::window(Boundaries::MONTH, $at)[1];

        $row = $salaryRowId !== null
            ? UserTargetEarning::query()->whereKey($salaryRowId)->lockForUpdate()->first()
            : UserTargetEarning::query()->where([
                'user_id' => $userId,
                'user_agency_id' => $agencyId,
                'period_type' => UnitTargetLedger::PERIOD_TYPE,
                'period_start' => $periodStart->format('Y-m-d'),
                'is_finished' => 0,
            ])->lockForUpdate()->first();

        if ($row === null && $salaryRowId !== null) {
            // The row a payout names cannot disappear - user_target_earnings is never
            // deleted - but if it ever did, silently crediting a different row
            // would move money to the wrong month.
            Log::critical('UnitTargetLedger: the salary row a unit payout was written to is gone; no reversal applied', [
                'user_id' => $userId,
                'user_target_earning_id' => $salaryRowId,
            ]);

            throw new \RuntimeException("Unit payout salary row {$salaryRowId} is missing.");
        }

        $units = max(0, $unitsDelta);

        if ($row === null) {
            // Built and saved rather than ::create()'d, so the BD event key is
            // on the instance before UserEarningsObserver::creating reads it.
            $fresh = new UserTargetEarning([
                'user_id' => $userId,
                'user_agency_id' => $agencyId,
                'month' => (int) $periodStart->month,
                'year' => (int) $periodStart->year,
                'period_type' => UnitTargetLedger::PERIOD_TYPE,
                'period_start' => $periodStart->format('Y-m-d'),
                'period_end' => $periodEnd->format('Y-m-d'),
                'is_finished' => 0,
                // No tier priced this and no tier ever will: the unit system
                // has no ladder. target_id stays null so nothing downstream
                // mistakes a unit row for a tiered one.
                'target_id' => null,
                'earning_usd' => $hostDelta,
                'agency_earning_usd' => $agencyDelta,
                'bd_commission_usd' => $bdDelta,
                // zero: a unit pays the host, the agency and the BD their typed amounts, and no app share
                'app_profit' => $appDelta,
                'target_diamonds' => $unitDiamonds,
                'achieved_diamond' => max(0, $diamondsDelta),
                'remaining_diamond' => max(0, (int) $remainderAfter),
                'diamond' => max(0, (int) $remainderAfter) . ' / ' . $unitDiamonds,
                'extras' => ['unit_target' => ['units' => $units, 'unit_diamonds' => $unitDiamonds]],
            ]);

            $fresh->bdEventKey = $bdEventKey;
            $fresh->save();

            return $fresh;
        }

        $extras = $row->extras;
        $extras = is_array($extras) ? $extras : [];
        $unitsSoFar = (int) ($extras['unit_target']['units'] ?? 0);

        $values = [
            'earning_usd' => bcadd((string) $row->earning_usd, $hostDelta, $scale),
            'agency_earning_usd' => bcadd((string) $row->agency_earning_usd, $agencyDelta, $scale),
            'bd_commission_usd' => bcadd((string) ($row->bd_commission_usd ?? '0'), $bdDelta, $scale),
            'app_profit' => bcadd((string) ($row->app_profit ?? '0'), $appDelta, $scale),
            'target_diamonds' => $unitDiamonds,
            'achieved_diamond' => max(0, (int) $row->achieved_diamond + $diamondsDelta),
            'extras' => ['unit_target' => ['units' => max(0, $unitsSoFar + $unitsDelta), 'unit_diamonds' => $unitDiamonds]],
        ];

        if ($remainderAfter !== null) {
            $values['remaining_diamond'] = max(0, $remainderAfter);
            $values['diamond'] = max(0, $remainderAfter) . ' / ' . $unitDiamonds;
        }

        $row->bdEventKey = $bdEventKey;
        $row->update($values);

        return $row;
    }

    /**
     * The host's, the agency's and the BD's amounts for ONE unit, as typed: unit_amount, agency_amount, bd_amount -
     * decimal strings at the column's scale, each party exactly its figure,
     * nothing derived from a rate or a percentage and no app share. The BD's
     * amount is owed only where a BD is entitled (the add-on installed and
     * the agency under a BD); otherwise it is 0 and goes to nobody.
     *
     * @return array{host: string, agency: string, bd: string, app: string, rate: ?float}|null null for a version without amounts
     */
    public function perUnitAmounts(UnitTargetPolicy $policy, int $agencyId): ?array
    {
        if (! $policy->pricesUnits()) {
            return null;
        }

        $scale = UnitTargetPolicy::AMOUNT_SCALE;
        $zero = '0.' . str_repeat('0', $scale);

        return [
            'host' => bcadd((string) $policy->unit_amount, '0', $scale),
            'agency' => bcadd((string) $policy->agency_amount, '0', $scale),
            'bd' => \Modules\AgencyApp\Services\Earnings\BdEntitlement::forAgency($agencyId) ? bcadd((string) ($policy->bd_amount ?? '0'), '0', $scale) : $zero,
            'app' => $zero,
            // For the record only (unit_target_payouts.target_rate_diamonds_per_usd): the coin's price this version's amounts
            // were split at (its coin_rate), the coin's price now for a version typed in dollars. Nothing above is priced from
            // it (it read the old target rate nothing writes any more).
            'rate' => (int) ($policy->coin_rate ?? 0) > 0
                ? (float) $policy->coin_rate
                : \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::recordedRate(),
        ];
    }
}
