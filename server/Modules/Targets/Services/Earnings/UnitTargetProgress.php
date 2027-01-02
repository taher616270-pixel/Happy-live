<?php

namespace Modules\Targets\Services\Earnings;

use App\Models\User;
use Modules\Targets\Entities\UnitTargetCounter;
use Modules\Targets\Entities\UnitTargetPolicy;

/**
 * What the host's own screen shows of the unit system: his counter and the distance to the next unit. It only reads.
 */
final class UnitTargetProgress
{
    public function of(?User $user): array
    {
        $live = UnitTargetSystem::isUnit();

        if (! $live) {
            // no read of the epoch while tiered: it is remembered for ever, and a read inside a switch's transaction would pin
            // the old answer. Under the tiered system the host has no unit counter.
            return [
                'system' => UnitTargetSystem::current(),
                'active' => false,
                'unit_diamonds' => 0,
                'unit_amount' => null,
                'counted_diamonds' => 0,
                'units_paid' => 0,
                'current_unit_diamonds' => 0,
                'diamonds_to_next_unit' => 0,
            ];
        }

        $policy = UnitTargetPolicy::inForceAt();
        $counter = $user ? UnitTargetCounter::query()->where('user_id', $user->id)->first() : null;
        $epoch = UnitTargetLedger::currentEpoch();

        // A counter left over from a previous epoch is already zero as far as
        // this count is concerned - the reset happens on the next accrual, and
        // the screen must not show the host a number that is about to vanish.
        $stale = $counter !== null && (int) $counter->epoch !== $epoch;
        $counted = $stale || ! $counter ? 0 : (int) $counter->counted_diamonds;
        $remainder = $stale || ! $counter ? 0 : $counter->remainder();
        $unitsPaid = $stale || ! $counter ? 0 : (int) $counter->units_paid;

        $unitDiamonds = $policy ? (int) $policy->unit_diamonds : 0;

        return [
            'system' => UnitTargetSystem::current(),
            'active' => $policy !== null && UnitTargetLedger::isEligible($user),
            'unit_diamonds' => $unitDiamonds,
            'unit_amount' => $policy ? (string) $policy->unit_amount : null,
            'counted_diamonds' => $counted,
            'units_paid' => $unitsPaid,
            'current_unit_diamonds' => max(0, $remainder),
            'diamonds_to_next_unit' => $unitDiamonds > 0 ? max(0, $unitDiamonds - $remainder) : 0,
        ];
    }
}
