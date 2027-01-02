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
use Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod;
use Modules\AgencyApp\Services\Earnings\HostEarningsService;
use Modules\AgencyApp\Services\Earnings\TargetEarningCloseLedger;
use Modules\Targets\Entities\TargetSystemSwitchHost;
use Modules\Targets\Entities\UnitTargetPolicy;
use Modules\Targets\Entities\UnitTargetSystemChange;
use Modules\Targets\Services\Earnings\TargetSystemSwitchQueue;
use Modules\Targets\Services\Earnings\UnitTargetCarryReturn;
use Modules\Targets\Services\Earnings\UnitTargetLedger;
use Modules\Targets\Services\Earnings\UnitTargetSystem;

/**
 * The boundary between the two target systems
 * Settled host by host from the queue
 * the switch wrote (f_targets__switch_hosts.
 *
 * THE TWO THINGS THIS EXISTS TO PREVENT: a host paid twice across the flip
 * (once by the tiered engine for the window that was running, again by the
 * unit engine for the same diamonds), and a host whose diamonds are lost at
 * the flip (progress that reached no tier, or a unit remainder that never
 * completed a unit).
 *
 * TIERED -> UNIT. Every host in the queue has his open tiered window
 * recalculated once, with the tiered engine, under the rules and the ladder
 * it ran under (UserEarningsObserver credits the DIFFERENCE, so a host whose
 * window has not moved since the last sweep is paid nothing). The window's
 * net diamonds ABOVE THE TIER IT ACHIEVED are then carried into the unit
 * counter and paid as whole units right away, at the policy that was in
 * force at the switch (owner's example: 40,000 unachieved under a 100,000
 * tier, 10,000 diamonds = $1 -> $4.00 the moment the switch settles). The
 * row is closed with closed_by = 'system_switch'. A second open row of the
 * same host (an older period) is settled and closed with no carry, so
 * the same diamonds are not carried twice.
 *
 * UNIT -> TIERED. Each host's unpaid remainder is handed back to the tiered
 * window as a returned carry, credited to the switch instant clamped into
 * the window that is open when this runs (never a day inside a window that
 * has already closed), and the open unit rows are closed.
 *
 * IDEMPOTENT. Every host's row moves pending -> done under its lock; the
 * carry is claimed by an accrual key unique per (switch, host, net figure);
 * a retry of this job re-reads the queue and finds nothing left to do.
 *
 * A FAILED HOST IS NAMED, NOT LOGGED AWAY: his row goes to `failed` with the
 * error, the host is recorded in target_earning_unsettled_hosts (the same
 * review list a failed sweep uses), the job retries him up to MAX_ATTEMPTS
 * and then leaves him there for the operator.
 *
 * NO PATH IN THIS CLASS MAY EVER RECOMPUTE A ROW ALREADY CLOSED
 * (is_finished = 1) - both halves only ever touch OPEN rows.
 */
class SettleTargetSystemSwitch implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;

    public $backoff = [60, 120, 300];

    public function __construct(private int $changeId)
    {
    }

    public function handle(UnitTargetLedger $ledger, ?UnitTargetCarryReturn $carries = null): void
    {
        $change = UnitTargetSystemChange::query()->find($this->changeId);

        if ($change === null) {
            return;
        }

        // A SETTLEMENT IS ONLY EVER VALID FOR THE FLIP THAT IS STILL THE LIVE
        // ONE. A backed-up `wallet` queue is enough for this to arrive after a
        // newer switch: the newer switch's own settlement settles these hosts
        // (their rows were marked superseded when it was recorded), and
        // running the old one now would zero remainders and close rows WHILE
        // THE OTHER SYSTEM IS LIVE.
        $latest = (int) UnitTargetSystemChange::query()->max('id');

        if ($latest !== $this->changeId) {
            TargetSystemSwitchQueue::supersedeOlderThan($latest);

            Log::warning('SettleTargetSystemSwitch: refused to settle a superseded switch', [
                'change_id' => $this->changeId,
                'latest_change_id' => $latest,
            ]);

            return;
        }

        $liveIsUnit = UnitTargetSystem::isUnit();

        // A change row with no queue behind it: recorded before this queue
        // existed (a switch in flight at the deploy) or written past
        // UnitTargetSystem::switchTo(). Its hosts are the ones open NOW, the
        // same set the settlement used to derive for itself.
        if (! TargetSystemSwitchHost::query()->where('change_id', $change->id)->exists()) {
            TargetSystemSwitchQueue::enqueueHostsOf($change, $change->from_period);
        }

        if ($change->to_system === UnitTargetSystem::UNIT) {
            if (! $liveIsUnit) {
                Log::warning('SettleTargetSystemSwitch: refused to settle a switch TO unit while the live system is tiered', [
                    'change_id' => $this->changeId,
                ]);

                return;
            }

            $this->settleTieredWindows($ledger, $change);

            return;
        }

        if ($liveIsUnit) {
            Log::warning('SettleTargetSystemSwitch: refused to settle a switch AWAY from unit while the unit system is live', [
                'change_id' => $this->changeId,
            ]);

            return;
        }

        $this->returnUnitCarries($carries ?? app(UnitTargetCarryReturn::class), $change);
    }

    // ------------------------------------------------------------ tiered -> unit

    private function settleTieredWindows(UnitTargetLedger $ledger, UnitTargetSystemChange $change): void
    {
        $switchInstant = Carbon::parse($change->created_at);
        $policy = $change->policy_id ? UnitTargetPolicy::query()->find($change->policy_id) : null;

        $settled = 0;
        $retry = 0;

        TargetSystemSwitchHost::query()
            ->where('change_id', $change->id)
            ->where('direction', TargetSystemSwitchHost::TO_UNIT)
            ->whereIn('state', [TargetSystemSwitchHost::PENDING, TargetSystemSwitchHost::FAILED])
            ->orderBy('id')
            ->chunkById(200, function ($rows) use (&$settled, &$retry, $ledger, $change, $switchInstant, $policy) {
                foreach ($rows as $queued) {
                    $outcome = $this->settleOneHostToUnit($ledger, $change, $queued, $switchInstant, $policy);

                    if ($outcome === true) {
                        $settled++;
                    } elseif ($outcome === false) {
                        $retry++;
                    }
                }
            });

        Log::info('SettleTargetSystemSwitch: settled the open tiered windows', [
            'change_id' => $change->id,
            'settled' => $settled,
            'retryable_failures' => $retry,
        ]);

        if ($retry > 0) {
            // The hosts that failed are back on the queue with their error;
            // try them again after the first backoff. A host out of attempts
            // stays `failed` and is already on the unsettled-hosts list.
            self::dispatch($this->changeId)->delay($this->backoff[0])->onQueue('wallet');
        }

        ReconcileTargetSystemSwitchCarry::scheduleFirstPass($change->id);
    }

    /**
     * @return bool|null true settled, false failed (retryable or not), null not claimable (done/superseded/taken)
     */
    private function settleOneHostToUnit(UnitTargetLedger $ledger, UnitTargetSystemChange $change, TargetSystemSwitchHost $queued, Carbon $switchInstant, ?UnitTargetPolicy $policy): ?bool
    {
        try {
            return DB::transaction(function () use ($ledger, $change, $queued, $switchInstant, $policy) {
                $row = TargetSystemSwitchQueue::claim((int) $queued->id);

                if ($row === null) {
                    return null;
                }

                // THE COUNTER'S LOCK IS THE FIRST READ OF THIS HOST'S MONEY. A gift
                // accrual that commits between the window read below and the seed
                // would otherwise queue on the counter with "not carried yet"
                // already decided and count twice. Counter first,
                // then the salary rows: the same order accrue() takes.
                $ledger->lockCounter((int) $row->user_id, (int) $change->id);

                $user = User::query()->find($row->user_id);

                $openTiered = fn () => UserTargetEarning::query()
                    ->where('user_id', $row->user_id)
                    ->where('is_finished', 0)
                    ->where('period_type', '!=', UnitTargetLedger::PERIOD_TYPE)
                    ->orderByDesc('id')
                    ->lockForUpdate()
                    ->get();

                // Every open tiered window of this host, newest first.
                $open = $openTiered();

                if ($open->isEmpty() && $user && UnitTargetLedger::isEligible($user)) {
                    // No open window (a host queued for a returned carry nobody
                    // scored yet - see TargetSystemSwitchQueue): open it under
                    // the tiered rules for the window the switch stands in,
                    // then settle it like any other. A window with nothing in
                    // it opens no row and there is nothing to carry.
                    $periodType = (string) ($row->period_type ?: AgencyTargetPeriod::type());
                    [$month, $year] = AgencyTargetPeriod::filedMonth(Carbon::parse(AgencyTargetPeriod::bounds($switchInstant, $periodType)[0]));
                    (new HostEarningsService($user, month: (int) $month, year: (int) $year, anchor: $switchInstant, periodTypeOverride: $periodType))
                        ->calculateTarget((int) $month, (int) $year, underTheTieredRulesRegardless: true);

                    $open = $openTiered();
                }

                $carryRow = $this->windowThatCarries($open, (string) $row->period_type, $switchInstant);

                $carry = 0;
                $netSeen = null;
                $rawSeen = null;
                $carryAnchor = $switchInstant;

                foreach ($open as $earning) {
                    $periodType = $earning->period_type ?: $row->period_type;
                    [$windowStart, $windowEnd] = $this->windowOf($earning, $periodType);
                    $anchor = $windowEnd->lessThan($switchInstant) ? $windowEnd : $switchInstant;
                    // The tier this row had been paid for BEFORE the final
                    // pass: a tier removed from the ladder between the
                    // achievement and the switch leaves the dollars on the
                    // row (neverBelowWhatWasAlreadyPaid) but the final pass
                    // writes target_diamonds = 0 - those diamonds were still
                    // paid for and must not carry as well.
                    $tierBefore = (int) $earning->target_diamonds;

                    if ($user) {
                        // The final pass has to run the tiered engine while the
                        // live system already says 'unit', so it asks for it
                        // explicitly. periodTypeOverride: the window THIS ROW
                        // ran on, never one period for every row.
                        (new HostEarningsService($user, month: (int) $earning->month, year: (int) $earning->year, anchor: $anchor, periodTypeOverride: $periodType))
                            ->calculateTarget((int) $earning->month, (int) $earning->year, underTheTieredRulesRegardless: true);

                        if ($carryRow !== null && (int) $earning->id === (int) $carryRow->id) {
                            $earning->refresh();

                            $agencyId = (int) $earning->user_agency_id;
                            $netSeen = (int) floor(HostEarningsService::netDiamondsForWindow($user, $periodType, (int) $earning->month, (int) $earning->year, $windowStart, $windowEnd, $agencyId));
                            $rawSeen = (int) floor(HostEarningsService::rawReceivedForWindow($user, $periodType, (int) $earning->month, (int) $earning->year, $windowStart, $windowEnd, $agencyId));
                            // The tier the window achieved consumed its own
                            // diamonds (paid under the tiered rules); only
                            // what lies above it is carried. 0 when no tier
                            // was reached: everything carries.
                            $carry = max(0, $netSeen - max($tierBefore, (int) $earning->target_diamonds));
                            // The carry's offset is dated INSIDE this window
                            // (the anchor), never past its end: the window is
                            // what the reconciliation re-reads, and an offset
                            // outside it would make the carry look uncounted.
                            $carryAnchor = $anchor;
                        }
                    }

                    // Closed whether or not the host still exists: an open row
                    // nobody can recalculate is exactly the row a later sweep
                    // would restate under the wrong system.
                    DB::table('user_target_earnings')
                        ->where('id', $earning->id)
                        ->where('is_finished', 0)
                        ->update([
                            'is_finished' => 1,
                            'closed_by' => UnitTargetLedger::CLOSED_BY_SYSTEM_SWITCH,
                        ]);
                }

                if ($carry > 0 && $carryRow !== null) {
                    $ledger->seedCarry(
                        (int) $row->user_id,
                        (int) $carryRow->user_agency_id,
                        $carry,
                        (int) $change->id,
                        self::carryKey((int) $change->id, (int) $row->user_id, $netSeen),
                        $policy,
                        $carryAnchor->getTimestamp()
                    );
                }

                $row->forceFill([
                    'state' => TargetSystemSwitchHost::DONE,
                    'earning_row_id' => $carryRow?->id,
                    'agency_id' => $carryRow ? (int) $carryRow->user_agency_id : (int) $row->agency_id,
                    'carry_diamonds' => $carry,
                    'net_seen' => $netSeen,
                    'raw_total_seen' => $rawSeen,
                    'last_error' => null,
                    'settled_at' => Carbon::now(),
                ])->save();

                return true;
            }, 1);
        } catch (\Throwable $e) {
            $this->recordFailure($queued, $e);

            return false;
        }
    }

    /**
     * The accrual key of a carry: one per (switch, host, net figure). The
     * figure is part of it so a reconciliation pass that finds MORE net
     * diamonds later (a gift still in the increment-diamond queue at the
     * first pass) seeds the difference under a new key, and a replay of the
     * same figure is a no-op.
     */
    public static function carryKey(int $changeId, int $userId, ?int $netSeen): string
    {
        return 'switch-carry:' . $changeId . ':' . $userId . ':' . (int) $netSeen;
    }

    /**
     * Of a host's open tiered rows, the ONE whose unachieved diamonds carry:
     * the row of the period the app was running on at the switch and whose
     * window contains the switch instant; failing that, the newest open row.
     * Every other open row (an older period left open) is closed with
     * no carry - its diamonds are the same monthly diamonds and would be
     * carried twice.
     */
    private function windowThatCarries($open, string $fromPeriod, Carbon $switchInstant): ?UserTargetEarning
    {
        foreach ($open as $earning) {
            $periodType = $earning->period_type ?: $fromPeriod;

            if ($periodType !== $fromPeriod) {
                continue;
            }

            [$start, $end] = $this->windowOf($earning, $periodType);

            if ($switchInstant->betweenIncluded($start, $end)) {
                return $earning;
            }
        }

        return $open->first();
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function windowOf(UserTargetEarning $earning, string $periodType): array
    {
        if ($earning->period_start && $earning->period_end) {
            return [
                Boundaries::startOfDate($earning->period_start),
                Boundaries::window(Boundaries::DAY, Boundaries::startOfDate($earning->period_end))[1],
            ];
        }

        // A legacy row written before period_start/period_end existed.
        [$start, $end] = AgencyTargetPeriod::boundsForMonth((int) $earning->month, (int) $earning->year, $periodType);

        return [Carbon::parse($start), Boundaries::window(Boundaries::DAY, $end)[1]];
    }

    // ------------------------------------------------------------ unit -> tiered

    private function returnUnitCarries(UnitTargetCarryReturn $carries, UnitTargetSystemChange $change): void
    {
        $switchInstant = Carbon::parse($change->created_at);
        $epoch = TargetSystemSwitchQueue::epochClosedBy($change);

        // THE DAY THE RETURNED CARRY IS CREDITED TO: the switch instant,
        // unless the window it fell in has already closed by the time this
        // runs (a switch in the last minute of a week, a queue a few minutes
        // behind) - then the first day of the window open now. Never a day
        // inside a closed window: nothing sweeps those again, and the carry
        // would be lost (the remainder must never be lost).
        [$openStart] = AgencyTargetPeriod::bounds(Carbon::now());
        $openStart = Carbon::parse($openStart);
        $creditedDate = $switchInstant->lessThan($openStart) ? $openStart->toDateString() : $switchInstant->toDateString();

        $returned = 0;
        $retry = 0;

        TargetSystemSwitchHost::query()
            ->where('change_id', $change->id)
            ->where('direction', TargetSystemSwitchHost::TO_TIERED)
            ->whereIn('state', [TargetSystemSwitchHost::PENDING, TargetSystemSwitchHost::FAILED])
            ->orderBy('id')
            ->chunkById(200, function ($rows) use (&$returned, &$retry, $carries, $epoch, $creditedDate) {
                foreach ($rows as $queued) {
                    try {
                        $carry = DB::transaction(function () use ($carries, $queued, $epoch, $creditedDate) {
                            $row = TargetSystemSwitchQueue::claim((int) $queued->id);

                            if ($row === null) {
                                return null;
                            }

                            $carry = $carries->returnOneCarry((int) $row->user_id, $epoch, $creditedDate);

                            $row->forceFill([
                                'state' => TargetSystemSwitchHost::DONE,
                                'carry_diamonds' => $carry,
                                'last_error' => null,
                                'settled_at' => Carbon::now(),
                            ])->save();

                            return $carry;
                        }, 1);

                        if ($carry !== null) {
                            $returned++;
                        }
                    } catch (\Throwable $e) {
                        $this->recordFailure($queued, $e);
                        $retry++;
                    }
                }
            });

        $closed = $carries->closeOpenUnitRows();

        Log::info('SettleTargetSystemSwitch: closed the open unit rows', [
            'change_id' => $change->id,
            'rows' => $closed,
            'carries_returned' => $returned,
            'retryable_failures' => $retry,
        ]);

        if ($retry > 0) {
            self::dispatch($this->changeId)->delay($this->backoff[0])->onQueue('wallet');
        }
    }

    // ------------------------------------------------------------ failure

    private function recordFailure(TargetSystemSwitchHost $queued, \Throwable $e): void
    {
        $error = get_class($e) . ': ' . $e->getMessage();

        // Attempts were counted by claim() inside the transaction that just
        // rolled back, so count this one here.
        DB::table('f_targets__switch_hosts')
            ->where('id', $queued->id)
            ->whereIn('state', [TargetSystemSwitchHost::PENDING, TargetSystemSwitchHost::FAILED])
            ->update([
                'state' => TargetSystemSwitchHost::FAILED,
                'attempts' => DB::raw('attempts + 1'),
                'last_error' => mb_substr($error, 0, 2000),
                'updated_at' => Carbon::now(),
            ]);

        // On the review list the sweep already uses, under the window the
        // host's newest open row stands on.
        try {
            $earning = UserTargetEarning::query()
                ->where('user_id', $queued->user_id)
                ->where('is_finished', 0)
                ->orderByDesc('id')
                ->first(['month', 'year', 'period_type']);

            $periodType = $earning?->period_type ?: ($queued->period_type ?: AgencyTargetPeriod::type());
            $now = Carbon::now();

            TargetEarningCloseLedger::recordUnsettled(
                (int) ($earning?->month ?? $now->month),
                (int) ($earning?->year ?? $now->year),
                $now,
                $periodType,
                [(int) $queued->user_id => 'system_switch #' . $queued->change_id . ': ' . $error]
            );
        } catch (\Throwable $inner) {
            Log::error('SettleTargetSystemSwitch: could not record the failed host on the unsettled list', [
                'change_id' => $queued->change_id,
                'user_id' => $queued->user_id,
                'error' => $inner->getMessage(),
            ]);
        }

        Log::critical('SettleTargetSystemSwitch: a host was NOT settled at the switch', [
            'change_id' => $queued->change_id,
            'user_id' => $queued->user_id,
            'error' => $error,
        ]);
    }

    public function failed(\Throwable $exception): void
    {
        Log::critical('SettleTargetSystemSwitch permanently failed: the target-system boundary was not settled', [
            'change_id' => $this->changeId,
            'error' => $exception->getMessage(),
        ]);
    }
}
