<?php

namespace Modules\Targets\Services\Earnings;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod;
use Modules\Targets\Entities\TargetSystemSwitchHost;
use Modules\Targets\Entities\UnitTargetCounter;
use Modules\Targets\Entities\UnitTargetSystemChange;

/**
 * The per-host queue of a switch of the target system
 * (f_targets__switch_hosts): who has to be settled, by which switch, and
 * where each one got to.
 *
 * Written at T inside the switch's own transaction (UnitTargetSystem::
 * switchTo), read and advanced by SettleTargetSystemSwitch and the
 * reconciliation pass. Every state change is a conditional UPDATE on the
 * row's current state, so two workers on the same switch cannot both settle
 * one host.
 */
final class TargetSystemSwitchQueue
{
    /**
     * Every host the switch to $change->to_system has to settle, as pending
     * rows. Called inside the switch transaction, before it commits.
     */
    public static function enqueueHostsOf(UnitTargetSystemChange $change, ?string $fromPeriod): void
    {
        $now = Carbon::now();
        $rows = [];

        if ($change->to_system === UnitTargetSystem::UNIT) {
            // Every host with an open tiered window: that window is settled
            // under the tiered rules and its unachieved diamonds carried.
            $open = UserTargetEarning::query()
                ->where('is_finished', 0)
                ->where('period_type', '!=', UnitTargetLedger::PERIOD_TYPE)
                ->orderBy('user_id')
                ->orderByDesc('id')
                ->get(['user_id', 'user_agency_id', 'period_type']);

            $byUser = [];

            foreach ($open->groupBy('user_id') as $userId => $hostRows) {
                $byUser[(int) $userId] = (int) $hostRows->first()->user_agency_id;
            }

            // A HOST WHOSE RETURNED CARRY HAS NOT BEEN SCORED YET:
            // unit -> tiered handed his remainder to the
            // window as a returned carry, and the system flips back to unit
            // before any tiered sweep reopened his row. No open row, so he
            // would not be here - and the carry would sit in
            // unit_target_returned_carries for ever, scored by nobody. He is
            // queued; the settlement opens his window under the tiered rules
            // first and then carries what it finds.
            [$windowStart, $windowEnd] = AgencyTargetPeriod::bounds($now, $fromPeriod);
            $unscored = DB::table('unit_target_returned_carries')
                ->whereBetween('credited_date', [Carbon::parse($windowStart)->toDateString(), Carbon::parse($windowEnd)->toDateString()])
                ->where('diamonds', '>', 0)
                ->whereNotIn('user_id', array_keys($byUser))
                ->get(['user_id', 'agency_id']);

            foreach ($unscored as $carry) {
                $byUser[(int) $carry->user_id] ??= (int) $carry->agency_id;
            }

            foreach ($byUser as $userId => $agencyId) {
                $rows[] = [
                    'change_id' => (int) $change->id,
                    'user_id' => $userId,
                    'agency_id' => $agencyId,
                    'direction' => TargetSystemSwitchHost::TO_UNIT,
                    'state' => TargetSystemSwitchHost::PENDING,
                    'period_type' => $fromPeriod,
                    'policy_id' => $change->policy_id ? (int) $change->policy_id : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        } else {
            // Every host with an unpaid remainder in the count this switch
            // closes, or an open unit row: the remainder goes back to the
            // tiered window, the row is closed.
            $epoch = self::epochClosedBy($change);

            $byUser = [];

            UnitTargetCounter::query()
                ->where('epoch', $epoch)
                ->whereColumn('counted_diamonds', '>', 'consumed_diamonds')
                ->get(['user_id'])
                ->each(function ($counter) use (&$byUser) {
                    $byUser[(int) $counter->user_id] = 0;
                });

            UserTargetEarning::query()
                ->where('is_finished', 0)
                ->where('period_type', UnitTargetLedger::PERIOD_TYPE)
                ->get(['user_id', 'user_agency_id'])
                ->each(function ($row) use (&$byUser) {
                    $byUser[(int) $row->user_id] = (int) $row->user_agency_id;
                });

            if ($byUser !== []) {
                $agencies = DB::table('users')->whereIn('id', array_keys($byUser))->pluck('agency_id', 'id');
            }

            foreach ($byUser as $userId => $agencyId) {
                $rows[] = [
                    'change_id' => (int) $change->id,
                    'user_id' => $userId,
                    'agency_id' => $agencyId ?: (int) ($agencies[$userId] ?? 0),
                    'direction' => TargetSystemSwitchHost::TO_TIERED,
                    'state' => TargetSystemSwitchHost::PENDING,
                    'period_type' => $fromPeriod,
                    'policy_id' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            // insertOrIgnore: the unique (change_id, user_id) key makes a
            // replayed enqueue a no-op rather than a failure.
            DB::table('f_targets__switch_hosts')->insertOrIgnore($chunk);
        }
    }

    /** The rows of every older switch that were never worked: this switch settles their hosts instead. */
    public static function supersedeOlderThan(int $changeId): int
    {
        return DB::table('f_targets__switch_hosts')
            ->where('change_id', '<', $changeId)
            ->whereIn('state', [TargetSystemSwitchHost::PENDING, TargetSystemSwitchHost::FAILED])
            ->update([
                'state' => TargetSystemSwitchHost::SUPERSEDED,
                'updated_at' => Carbon::now(),
            ]);
    }

    /**
     * The count a switch away from unit closed: the newest switch TO unit
     * before it, or 0 when the unit system was live with no recorded switch
     * (the same value UnitTargetLedger stamps such a count with).
     */
    public static function epochClosedBy(UnitTargetSystemChange $change): int
    {
        return (int) (UnitTargetSystemChange::query()
            ->where('to_system', UnitTargetSystem::UNIT)
            ->where('id', '<', $change->id)
            ->max('id') ?? 0);
    }

    /**
     * Take one host's row for work: pending -> pending with attempts + 1,
     * under the row lock. Returns null when another worker has it or it is
     * no longer workable (done, superseded, out of attempts).
     */
    public static function claim(int $rowId): ?TargetSystemSwitchHost
    {
        $row = TargetSystemSwitchHost::query()->whereKey($rowId)->lockForUpdate()->first();

        if ($row === null || ! $row->isWorkable()) {
            return null;
        }

        $row->attempts = (int) $row->attempts + 1;
        $row->state = TargetSystemSwitchHost::PENDING;
        $row->save();

        return $row;
    }
}
