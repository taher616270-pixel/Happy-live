<?php

namespace Modules\Targets\Services\Earnings;

use App\Support\Boundaries;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\Targets\Entities\UnitTargetCounter;
use Modules\Targets\Entities\UnitTargetDiamondOffset;
use Modules\Targets\Entities\UnitTargetReturnedCarry;

/**
 * A switch away from the unit system: each host's unpaid carry goes back to the tiered engine, and the open unit salary rows close.
 *
 * The counter is zeroed by the switch, so a carry below a full unit would be paid by nobody: the unit engine dropped it and the
 * tiered engine still subtracts its offset. It is credited to a day of the window open now (never to the days the diamonds came
 * from, whose windows may be closed), and ADDED there as a returned carry, the mirror of the offset that is subtracted. The
 * offset rows are read, newest first, only to book each slice to the agency it accrued under; they are never written, or a
 * switch back inside the same window would count the carry twice.
 */
final class UnitTargetCarryReturn
{
    /**
     * Every host's unpaid carry of the count $epoch, one host at a time (returnOneCarry). Idempotent like it.
     *
     * @return int how many hosts had a carry returned
     */
    public function returnUnpaidCarryToTheTieredEngine(int $epoch, ?string $creditedDate = null): int
    {
        $hosts = 0;

        UnitTargetCounter::query()
            ->where('epoch', $epoch)
            ->whereColumn('counted_diamonds', '>', 'consumed_diamonds')
            ->orderBy('id')
            ->chunkById(200, function ($counters) use (&$hosts, $epoch, $creditedDate) {
                foreach ($counters as $counter) {
                    if ($this->returnOneCarry((int) $counter->user_id, $epoch, $creditedDate) > 0) {
                        $hosts++;
                    }
                }
            });

        return $hosts;
    }

    /**
     * One host's unpaid carry, credited to $creditedDate (today when null; SettleTargetSystemSwitch passes the switch day, or the
     * first day of the open window when the switch's window has closed). Idempotent: the counter is left with nothing to return.
     *
     * @return int the diamonds returned (0 when there was no carry, or the counter moved to a newer count)
     */
    public function returnOneCarry(int $userId, int $epoch, ?string $creditedDate = null): int
    {
        return (int) DB::transaction(function () use ($userId, $epoch, $creditedDate) {
            // the epoch again under the lock: a counter that moved to a newer count since the chunk read it keeps its live carry
            $counter = UnitTargetCounter::query()
                ->where('user_id', $userId)
                ->where('epoch', $epoch)
                ->lockForUpdate()
                ->first();

            if (! $counter) {
                return 0;
            }

            $carry = $counter->remainder();

            if ($carry <= 0) {
                return 0;
            }

            $left = $carry;
            $today = $creditedDate ?? Boundaries::today();

            // newest day first, to book the carry to the agency it last accrued under; the offset rows are locked, never written
            $days = UnitTargetDiamondOffset::query()
                ->where('user_id', $userId)
                ->where('diamonds', '>', 0)
                ->orderByDesc('offset_date')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->get();

            foreach ($days as $day) {
                if ($left <= 0) {
                    break;
                }

                $take = min($left, (int) $day->diamonds);
                // credited to the open window's day, under the agency this slice accrued under
                UnitTargetReturnedCarry::add($userId, (int) $day->agency_id, $today, $take);
                $left -= $take;
            }

            if ($left > 0) {
                // the offsets hold less than the counter counted (a reversal under another agency, or a hand edit): the rest is logged
                Log::critical('UnitTargetLedger: could not return a host\'s whole unpaid carry to the tiered engine', [
                    'user_id' => $userId,
                    'carry' => $carry,
                    'unreturned' => $left,
                ]);
            }

            // The carry has been handed over: it is no longer this counter's.
            $counter->counted_diamonds = (int) $counter->consumed_diamonds;
            $counter->save();

            return $carry;
        }, 3);
    }

    /**
     * Close every open unit salary row. Nothing is paid here: an open unit row has already paid every dollar it shows.
     *
     * @return int how many rows were closed
     */
    public function closeOpenUnitRows(): int
    {
        return UserTargetEarning::query()
            ->where('period_type', UnitTargetLedger::PERIOD_TYPE)
            ->where('is_finished', 0)
            ->update([
                'is_finished' => 1,
                'closed_by' => UnitTargetLedger::CLOSED_BY_SYSTEM_SWITCH,
            ]);
    }
}
