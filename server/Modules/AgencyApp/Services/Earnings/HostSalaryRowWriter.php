<?php

namespace Modules\AgencyApp\Services\Earnings;

use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Carbon\Carbon;
use App\Models\User;
use Modules\AgencyApp\Entities\UserTarget;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Services\Diamonds\DiamondReadService;
use Modules\AgencyApp\Support\TargetPeriod;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

/** the host's salary row of the window: found, locked, reopened, written (the agencies split, card 7: moved verbatim out of HostEarningsService) */
trait HostSalaryRowWriter
{
    /**
     * The user_target upsert itself — NO wallet table, NO lock, NO
     * transaction of its own. Shared by updateSalaries() (called from inside
     * its own DB::transaction, over the locked window) and
     * updateProgressOnly() (called standalone, over nothing) — extracted
     * verbatim out of updateSalaries() so the wallet-moving path's behavior
     * is provably unchanged by this split (voice-room/meow-live-backend#192).
     */
    private function upsertUserTarget(
        User $user,
        Model $target,
        $hours,
        $days,
        $month_received,
        ?array $extra,
        ?Model $next_target,
        float $t,
        float $agency_usd,
        float $percentageAchieved,
        float $userObtainFloor = 0.0,
        float $agencyObtainFloor = 0.0
    ): void {
        try {
            $values = [
                'user_id'             => $user->id,
                'add_month'           => $this->month,
                'add_year'            => $this->year,
                'period_type'         => $this->periodType,
                'period_start'        => $this->startDate->format('Y-m-d'),
                'period_end'          => $this->endDate->format('Y-m-d'),
                'agency_id'           => $user->agency_id,
                'target_id' => @$target->id,
                'target_diamonds'     => @$target->diamonds ?? 0,
                'target_usd' => @$target->usd ?? 0,
                'target_hours'        => @$target->hours ?? 0,
                'target_days'         => @$target->days ?? 0,
                'target_agency_share' => @$target->agency_share ?? 0,
                'user_diamonds'       => $month_received,
                'user_hours'          => $hours,
                'user_days'           => $days,
                'extras'              => $extra !== null ? json_encode($extra) : null,
                // No tier above the achieved one => nothing left to the next target.
                'next_diamond'        => $next_target ? ($next_target->diamonds - $month_received) : 0,
            ];
            if (0.0 <= $t) {
                // voice-room/meow-live-backend#126: floored against what
                // user_target_earnings ALREADY holds as paid (0.0 for a caller with
                // nothing paid yet, e.g. a brand-new window) — never against
                // the highest figure this row has ever DISPLAYED, so a
                // genuine downward correction made before anything is paid
                // is never hidden. updateProgressOnly() never passes a floor
                // (both default to 0.0), by design: it must keep showing the
                // true live figure, unfloored.
                $values['user_obtain']   = max($t, $userObtainFloor);
                $values['agency_obtain'] = max($agency_usd * $percentageAchieved, $agencyObtainFloor);
            }
            // The key is the WINDOW, not the month. Under the default monthly
            // period this selects exactly the row (user_id, add_month,
            // add_year) always selected — period_start is a pure function of
            // that pair, and the migration backfilled every existing row to it
            // — so nothing about an already-stored target changes. Under a
            // shorter period it is what stops thirty daily windows overwriting
            // one another inside the same month, which the old key would have
            // done silently.
            UserTarget::query()->updateOrCreate([
                'user_id' => $user->id,
                'period_type' => $this->periodType,
                'period_start' => $this->startDate->format('Y-m-d'),
            ], $values);
        } catch (\Exception $e) {
            \Log::error('HostEarningsService: user_target upsert failed — reports/agency counters will miss this user', [
                'user_id' => $user->id,
                'month' => $this->month,
                'year' => $this->year,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * The open salary row for THIS window, unlocked — a read-only stand-in
     * for lockOpenSalaryRow() used only to pick which rate/weights snapshot
     * updateProgressOnly() previews at (resolveRateAndWeights() prefers a
     * frozen one when a row already carries it). Never reopens a closed row
     * the way reopenableClosedRow() does: a closed window's salary is
     * already committed, and a preview has nothing left to price for it.
     */
    private function findOpenSalaryRowForSnapshot(User $user): ?UserTargetEarning
    {
        return UserTargetEarning::query()->where([
            'user_id' => $user->id,
            'month' => $this->month,
            'year' => $this->year,
            'period_type' => $this->periodType,
            'period_start' => $this->startDate->format('Y-m-d'),
            'user_agency_id' => $user->agency_id,
            'is_finished' => 0,
        ])->orderByDesc('earning_usd')->orderBy('id')->first();
    }

    /**
     * dailyReport()'s progress refresh (voice-room/meow-live-backend#192).
     * Touches user_target ONLY — current_target / next_target /
     * percentage_achieved on the host-center screen need a row for THIS
     * window on a sub-monthly period, or they silently show the last window
     * that happened to hit a tier (AgencyHostCenterTargetPeriodTest).
     *
     * NEVER touches user_target_earnings, NEVER locks a salary row, NEVER opens a
     * transaction: by construction it can only reach pricing() (pure) and
     * upsertUserTarget() (writes user_target only) — never updateSalaries()
     * or lockSalaryRowForWindow(), which are the only two places money moves
     * in this class.
     *
     * QUIET WINDOW (no tier reached yet): writes nothing at all, exactly
     * like calculateRegularTarget()'s own quiet branch leaves user_target
     * untouched. AgencyService::dailyReport() must see NO row for today, not
     * an empty one — a row with target_id=null is still truthy, so
     * current_target would render as an object instead of the null the
     * quiet-day test asserts.
     */
    public function updateProgressOnly(): void
    {
        if (\App\Support\FeatureCalls::call('unit_targets.is_unit', false)) {
            return;
        }

        $user = $this->user;
        $this->diamondsMonth = $this->month;
        $this->diamondsYear = $this->year;
        $month_received = $this->diamondsInPeriod($user, $this->diamondsMonth, $this->diamondsYear);

        // a host is a member of an agency, whatever else he owns (owner 11-14: a host who owns a charge agency is a host)
        if ($user->agency_id == 0) {
            return;
        }
        $month_received += $this->carry(false)['diamonds'];

        $target = $this->regularTarget->getTarget($month_received, $this->accrualInstant());
        if (!$target) {
            return;
        }

        $times = $this->getHostingHours($user);
        $hours = $times?->hnum ?? 0;
        $days = $this->daysInPeriod($user, $times);

        $userSalarySnapshot = $this->findOpenSalaryRowForSnapshot($user);
        [, , $agency_usd, , , $percentageAchieved, $t] = $this->pricing($target, $hours, $days, $userSalarySnapshot);

        // The same ladder $target was read from, at the same instant - see
        // updateSalaries()'s identical read for why.
        $next_target = app(\Modules\AgencyApp\Contracts\TargetLadder::class)->levels($this->accrualInstant())->where('diamonds', '>', $month_received)->first();

        $this->upsertUserTarget($user, $target, $hours, $days, $month_received, [], $next_target, $t, $agency_usd, $percentageAchieved);
    }

    private function updateSalaries(User &$user, $hours, $target, $days, $month_received, ?array $extra, ?float $raw_received = null): float
    {
        return \DB::transaction(function () use ($user, $hours, $target, $days, $month_received, $extra, $raw_received) {
            // Locked FIRST: the snapshot decision below has to see the row
            // this pass is about to write, not a stale read from before the
            // lock — the same reasoning lockSalaryRowForWindow's own docblock
            // gives for re-reading the counter under the lock. The user is
            // locked before the rows, in the order a transfer takes them.
            $carry = $this->lockUserThenCarry($user);
            $userSalary = $this->lockSalaryRowForWindow($user, (float) $month_received, $carry['diamonds']);

            [$rate, $weights, $agency_usd, $app_profit_usd, $db_usd, $percentageAchieved, $t] = $this->pricing($target, $hours, $days, $userSalary);
            // what the window's transferred rows already paid each party is not paid again (owner 11-13: what went down stays, the new
            // agency takes what comes after): the whole window's due less that, never below 0
            $tDue = $t;
            $agencyDue = $agency_usd * $percentageAchieved;
            $bdDue = $db_usd * $percentageAchieved;
            $t = HostTransferCarry::owed($tDue, $carry['paid']['host']);
            $agencyNet = HostTransferCarry::owed($agencyDue, $carry['paid']['agency']);
            $bdNet = HostTransferCarry::owed($bdDue, $carry['paid']['bd']);
            $agency_usd = $percentageAchieved > 0 ? $agencyNet / $percentageAchieved : 0.0;

            // The same ladder $target was read from, at the same instant - a
            // ladder edit that landed between the two reads must not hand back
            // a "next tier" from a generation this row was not priced under
            // (voice-room/meow-live-backend#154 step 3).
            $next_target = app(\Modules\AgencyApp\Contracts\TargetLadder::class)->levels($this->accrualInstant())->where('diamonds', '>', $month_received)->first();

            // voice-room/meow-live-backend#126: $userSalary here is still the
            // row exactly as lockSalaryRowForWindow() returned it - loaded
            // under the lock, not yet touched by this pass's own update
            // below - so earning_usd/agency_earning_usd are exactly what
            // user_target_earnings already holds as PAID going into this pass
            // (0.0 for a row that does not exist yet, i.e. nothing paid).
            // Handed to upsertUserTarget() as a floor so a reopened/repriced
            // pass can never write a LOWER agencies.target_usd (via the
            // user_target triggers) than what was already actually paid,
            // even though $t/$agency_usd this pass can legitimately be
            // lower than the row's OWN last value (the same reasoning
            // neverBelowWhatWasAlreadyPaid() applies to user_target_earnings
            // itself - this only propagates that already-made decision to
            // user_target, never re-decides it).
            //
            // Gated on diamondsGenuinelyFell(), exactly like
            // floorUnlessDiamondsFell() below gates user_target_earnings' own
            // floor: a real downward correction (a reversed gift, a
            // consumed tier) must be visible on BOTH tables, never hidden on
            // one of them because it already committed here first.
            $userObtainFloor = 0.0;
            $agencyObtainFloor = 0.0;
            if ($userSalary && !$this->diamondsGenuinelyFell($userSalary, (float) $month_received, $raw_received)) {
                $userObtainFloor = (float) $userSalary->earning_usd;
                $agencyObtainFloor = (float) $userSalary->agency_earning_usd;
            }

            $this->upsertUserTarget($user, $target, $hours, $days, $month_received, $extra, $next_target, $t, $agency_usd, $percentageAchieved, $userObtainFloor, $agencyObtainFloor);

            $values = [
                'agency_earning_usd' => $agencyNet,
                // the hours to two decimals, whatever precision the mic log's SUM comes back in (5 since the rooms widened the column)
                'hours' => number_format((float) $hours, 2, '.', '') . ' / ' . (@$target->hours ?? 0),
                'days' => $days . ' / ' . ($target->days ?? 0),
                'diamond' => $month_received . ' / ' . @$target->diamonds ?? 0,
                'target_id' =>  @$target->id,
                'target_diamonds'     => @$target->diamonds ?? 0,
                'extras'               => $extra !==  null ? json_encode($extra) : 0,
                'app_profit' => $app_profit_usd * $percentageAchieved,
                'bd_commission_usd' =>  $bdNet,
                'carried_diamonds' => $carry['diamonds'],
                'carried_paid_host' => $carry['paid']['host'],
                'carried_paid_agency' => $carry['paid']['agency'],
                'carried_paid_bd' => $carry['paid']['bd'],
                'achieved_hours' =>   $hours ?? 0,
                'achieved_days' =>  $days ?? 0,
                'achieved_diamond' =>  $month_received ?? 0,
                'period_type' => $this->periodType,
                'period_start' => $this->startDate->format('Y-m-d'),
                'period_end' => $this->endDate->format('Y-m-d'),
                'raw_diamond_received' => $raw_received,

            ];
            if (0 < $t) $values['earning_usd'] = $t;

            if ($userSalary) {
                $values['remaining_diamond'] = ($month_received - (@$target->diamonds ?? 0));
                $userSalary->update($this->floorUnlessDiamondsFell($userSalary, $values, (float) $month_received, $raw_received));
            } else {
                $isValidSnapshot = $this->isSnapshotValid($rate, $weights);

                UserTargetEarning::query()->create([
                    'user_id' => $user->id,
                    'month' => $this->month,
                    'year' => $this->year,
                    'user_agency_id' => $user->agency_id,
                    'remaining_diamond' => ($month_received - (@$target->diamonds ?? 0)),
                    'target_id' => @$target->id,
                    'target_rate_diamonds_per_usd' => $isValidSnapshot ? $rate : null,
                    'share_diamonds_percent' => $isValidSnapshot ? $weights['diamonds'] : null,
                    'share_hours_percent' => $isValidSnapshot ? $weights['hours'] : null,
                    'share_days_percent' => $isValidSnapshot ? $weights['days'] : null,
                    ...$values
                ]);
            }

            return $t;
        });
    }

    /**
     * The row this window's salary is written to, locked; null when the window
     * has none yet and a new row is the right answer.
     *
     * RE-READ UNDER THE LOCK, EVERY PERIOD TYPE (corrected, fifth adversarial
     * review, sixth pass, 2026-09-24 - this guard's own docblock used to say
     * "sub-monthly windows are scored from the gift ledger, which nothing
     * consumes" as the reason to skip it there; the ladder counter reset
     * (TargetLadderDiamondOffset, TargetController::resetTargetDiamondCounter
     * ForLadderChange()) now writes to EVERY period type, so that sentence
     * is no longer true - a ladder edit can consume a sub-monthly window's
     * visible diamonds mid-pass exactly the same way ProcessTargetDiamonds
     * always could for monthly). The diamonds were read before this
     * transaction began; if a consuming write committed in that gap, this
     * pass found no open row and would otherwise pay the tier again from the
     * figure it read before the consumption
     * (voice-room/meow-live-backend#116). Taking the row lock first and
     * reading the counter after it sees any consumption that won the race. A
     * lower figure means exactly that, so the pass gives up rather than
     * writes: the exception rolls it back and leaves target_earning_needs_update
     * raised, and the next sweep recomputes from the consumed counter.
     *
     * REOPEN, DO NOT OPEN BESIDE. With no open row, a row of this window that
     * was closed because the host left the agency is reopened (see
     * reopenableClosedRow), so UserEarningsObserver credits the difference
     * against what it already paid instead of the whole window from zero.
     */
    private function lockSalaryRowForWindow(User $user, float $monthReceived, float $carriedDiamonds = 0.0): ?UserTargetEarning
    {
        $open = $this->lockOpenSalaryRow($user);

        if ($this->diamondsInPeriod($user, $this->diamondsMonth, $this->diamondsYear) + $carriedDiamonds < $monthReceived) {
            throw new DiamondsConsumedDuringEarningPass(
                "Host {$user->id}: the counter was consumed while this salary pass was running; "
                . 'left for the next sweep so the consumed tier is not paid again.'
            );
        }

        return $open ?? $this->reopenableClosedRow($user);
    }

    /**
     * A closed row of this window whose pay still belongs to the diamonds being
     * scored now, marked open again but not saved: the caller's update writes it
     * together with the new figures, so the observer diffs against the old ones.
     * It is marked closed_by = REOPENED_AFTER_AGENCY_CHANGE for the rest of the
     * window (see neverBelowWhatWasAlreadyPaid).
     *
     *   agency_change    always: leaving an agency consumes nothing, on any period.
     *   system_switch    always: settling a window at a target-system switch
     *                    consumes nothing either (#154). Without it, a
     *                    tiered -> unit -> tiered round trip inside one month
     *                    made the next sweep open a SECOND row for the window,
     *                    and the creating observer credited the whole window
     *                    again - measured, host 70.00 -> 140.00, agency 7.00 ->
     *                    14.00, with no race needed. The open-row unique index
     *                    cannot see it: a closed row's open_key is NULL.
     *   target_ladder_changed  NEVER (reverted, fifth adversarial review,
     *                    third pass, 2026-09-24 - owner's final rule):
     *                    a row closed for a ladder change is PERMANENT. The
     *                    "several edits, no new diamonds" problem this used
     *                    to solve by reopening is solved a different way now
     *                    - TargetController::resetTargetDiamondCounterFor
     *                    LadderChange() resets the diamond counter itself
     *                    (via TargetLadderDiamondOffset) so a second edit
     *                    with no new diamonds has nothing left to price, and
     *                    simply creates no new row at all rather than
     *                    reopening the old one.
     *   NULL (legacy)    only below monthly. Nothing consumes the ledger there, so
     *                    a closed legacy row is an agency change or the confirm-
     *                    button close #106 removed. A monthly NULL cannot be told
     *                    apart from a consumed tier, so it keeps the old
     *                    behaviour: a new row.
     *   target_consumed  never: the next salary is earned from new diamonds.
     *
     * Highest earning_usd first, for the reason lockOpenSalaryRow gives.
     */
    private function reopenableClosedRow(User $user): ?UserTargetEarning
    {
        $row = UserTargetEarning::query()->where([
            'user_id' => $user->id,
            'month' => $this->month,
            'year' => $this->year,
            'period_type' => $this->periodType,
            'period_start' => $this->startDate->format('Y-m-d'),
            'user_agency_id' => $user->agency_id,
            'is_finished' => 1,
        ])->where(function ($closedBy) {
            $closedBy->whereIn('closed_by', [
                UserTargetEarning::CLOSED_BY_AGENCY_CHANGE,
                UserTargetEarning::CLOSED_BY_SYSTEM_SWITCH,
            ]);

            if ($this->periodType !== TargetPeriod::MONTHLY) {
                $closedBy->orWhereNull('closed_by');
            }
        })->orderByDesc('earning_usd')->orderByDesc('id')->lockForUpdate()->first();

        if ($row) {
            $row->is_finished = 0;
            $row->closed_by = UserTargetEarning::REOPENED_AFTER_AGENCY_CHANGE;
        }

        return $row;
    }

    /**
     * The open salary row of this window, locked.
     *
     * Two open rows for one window exist on live data (#99: the quiet branch
     * wrote rows without a window until 99f64c5b, so the achieved branch opened
     * a second one beside each). Every row's earning_usd has already been credited
     * to the wallet by UserEarningsObserver, so the row to recompute is the one
     * carrying the most: recomputing any other re-credits money its twin
     * already paid. The duplicate itself is left for a reviewed data fix.
     */
    private function lockOpenSalaryRow(User $user): ?UserTargetEarning
    {
        $rows = UserTargetEarning::query()->where([
            'user_id' => $user->id,
            'month' => $this->month,
            'year' => $this->year,
            'period_type' => $this->periodType,
            'period_start' => $this->startDate->format('Y-m-d'),
            'user_agency_id' => $user->agency_id,
            'is_finished' => 0,
        ])->orderByDesc('earning_usd')->orderBy('id')->lockForUpdate()->get();

        if ($rows->count() > 1) {
            Log::error('HostEarningsService: more than one open salary row for one window', [
                'user_id' => $user->id,
                'agency_id' => $user->agency_id,
                'period_start' => $this->startDate->format('Y-m-d'),
                'row_ids' => $rows->pluck('id')->all(),
                'recomputed_id' => $rows->first()->id,
            ]);
        }

        return $rows->first();
    }
}
