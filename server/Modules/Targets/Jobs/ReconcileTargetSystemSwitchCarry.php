<?php

namespace Modules\Targets\Jobs;

use App\Support\Boundaries;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Services\Earnings\HostEarningsService;
use Modules\Targets\Entities\TargetSystemSwitchHost;
use Modules\Targets\Entities\UnitTargetPolicy;
use Modules\Targets\Entities\UnitTargetSystemChange;
use Modules\Targets\Services\Earnings\UnitTargetLedger;
use Modules\Targets\Services\Earnings\UnitTargetSystem;

/**
 * The diamonds that were still on their way when the switch settled.
 *
 * A gift committed before the switch books its monthly diamonds through
 * IncreaseDiamondJob on the `increment-diamond` queue. If that job ran AFTER
 * SettleTargetSystemSwitch computed the host's carry, its diamonds are in
 * the raw window total but were counted by neither engine: the tiered row
 * is closed, and the gift's unit accrual was never dispatched (the system
 * was tiered when it was sent). This pass re-reads each settled host's
 * window - the same net figure the carry came from, under the same anchor -
 * and seeds the difference into the counter under a key that names the new
 * figure, so a repeat of the same figure is a no-op.
 *
 * WHY THE NET FIGURE, NOT THE RAW ONE. A gift received AFTER the switch is
 * in the raw total too, but the unit engine counted it and booked its
 * offset (paid_as_units), which netDiamondsForWindow subtracts: it cancels
 * out. Only diamonds nobody counted survive into the difference.
 *
 * WHY TWO PASSES MUST AGREE. Between a post-switch gift's bucket write and
 * its unit accrual (two jobs on the same queue) the net figure is
 * transiently high. A difference is seeded only when two consecutive
 * passes, PASS_DELAY apart, read the same one: late pre-switch diamonds
 * are a fixed amount once the queue drains and stay; an in-flight gift's
 * figure moves. Up to MAX_PASSES passes, then the host is left as settled.
 */
class ReconcileTargetSystemSwitchCarry implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;

    public const MAX_PASSES = 4;

    /** Minutes between passes. */
    public const PASS_DELAY = 10;

    public function __construct(private int $changeId, private int $pass = 1)
    {
    }

    public static function scheduleFirstPass(int $changeId): void
    {
        self::dispatch($changeId, 1)->delay(Carbon::now()->addMinutes(self::PASS_DELAY))->onQueue('wallet');
    }

    public function handle(UnitTargetLedger $ledger): void
    {
        $change = UnitTargetSystemChange::query()->find($this->changeId);

        if ($change === null || $change->to_system !== UnitTargetSystem::UNIT) {
            return;
        }

        // Only for the live switch, exactly as the settlement itself: a
        // newer switch's own settlement answers for these hosts.
        if ((int) UnitTargetSystemChange::query()->max('id') !== $this->changeId || ! UnitTargetSystem::isUnit()) {
            return;
        }

        $policy = $change->policy_id ? UnitTargetPolicy::query()->find($change->policy_id) : null;
        $switchInstant = Carbon::parse($change->created_at);
        $seeded = 0;

        TargetSystemSwitchHost::query()
            ->where('change_id', $change->id)
            ->where('direction', TargetSystemSwitchHost::TO_UNIT)
            ->where('state', TargetSystemSwitchHost::DONE)
            ->whereNotNull('earning_row_id')
            ->where('reconcile_passes', '<', self::MAX_PASSES)
            ->orderBy('id')
            ->chunkById(200, function ($rows) use (&$seeded, $ledger, $change, $policy, $switchInstant) {
                foreach ($rows as $queued) {
                    try {
                        if ($this->reconcileOne($ledger, $change, (int) $queued->id, $policy, $switchInstant)) {
                            $seeded++;
                        }
                    } catch (\Throwable $e) {
                        Log::error('ReconcileTargetSystemSwitchCarry: a host could not be reconciled', [
                            'change_id' => $change->id,
                            'user_id' => $queued->user_id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            });

        Log::info('ReconcileTargetSystemSwitchCarry: pass finished', [
            'change_id' => $change->id,
            'pass' => $this->pass,
            'hosts_topped_up' => $seeded,
        ]);

        if ($this->pass < self::MAX_PASSES) {
            self::dispatch($this->changeId, $this->pass + 1)->delay(Carbon::now()->addMinutes(self::PASS_DELAY))->onQueue('wallet');
        }
    }

    /** @return bool whether a difference was seeded for this host */
    private function reconcileOne(UnitTargetLedger $ledger, UnitTargetSystemChange $change, int $rowId, ?UnitTargetPolicy $policy, Carbon $switchInstant): bool
    {
        return (bool) DB::transaction(function () use ($ledger, $change, $rowId, $policy, $switchInstant) {
            $row = TargetSystemSwitchHost::query()->whereKey($rowId)->lockForUpdate()->first();

            if ($row === null || $row->state !== TargetSystemSwitchHost::DONE || (int) $row->reconcile_passes >= self::MAX_PASSES) {
                return false;
            }

            $earning = UserTargetEarning::query()->find($row->earning_row_id);
            $user = User::query()->find($row->user_id);

            if ($earning === null || $user === null) {
                $row->forceFill(['reconcile_passes' => self::MAX_PASSES])->save();

                return false;
            }

            $periodType = $earning->period_type ?: $row->period_type;
            $windowStart = Boundaries::startOfDate($earning->period_start);
            $windowEnd = Boundaries::window(Boundaries::DAY, Boundaries::startOfDate($earning->period_end))[1];
            $agencyId = (int) $earning->user_agency_id;

            // The window's net figure, with the carries THIS switch already
            // seeded added back (each one booked an offset inside the window
            // when it was counted) - the same figure the settlement computed
            // before it seeded anything, so the two are comparable.
            $netNow = (int) floor(HostEarningsService::netDiamondsForWindow($user, $periodType, (int) $earning->month, (int) $earning->year, $windowStart, $windowEnd, $agencyId))
                + (int) $row->carry_diamonds;
            $delta = $netNow - (int) $row->net_seen;
            $stable = $row->net_previous_pass !== null && (int) $row->net_previous_pass === $netNow;

            $values = [
                'reconcile_passes' => (int) $row->reconcile_passes + 1,
                'net_previous_pass' => $netNow,
            ];

            if ($delta <= 0 || ! $stable) {
                $row->forceFill($values)->save();

                return false;
            }

            $counted = $ledger->seedCarry(
                (int) $row->user_id,
                $agencyId,
                $delta,
                (int) $change->id,
                SettleTargetSystemSwitch::carryKey((int) $change->id, (int) $row->user_id, $netNow),
                $policy,
                min($switchInstant, $windowEnd)->getTimestamp()
            );

            $values['net_seen'] = $netNow;
            $values['carry_diamonds'] = (int) $row->carry_diamonds + $counted;
            $row->forceFill($values)->save();

            Log::info('ReconcileTargetSystemSwitchCarry: late diamonds carried', [
                'change_id' => $change->id,
                'user_id' => $row->user_id,
                'diamonds' => $counted,
            ]);

            return $counted > 0;
        }, 1);
    }
}
