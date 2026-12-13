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

/** which level a host reached and at what price: the hours, the days, the rate and the weights (the agencies split, card 7: moved verbatim out of HostEarningsService) */
trait HostTargetCalculator
{
    /**
     * The achieved days inside the current period (owner 11-16): the days whose mic hours, summed over every voice room, reach the
     * admin's "hours that count a day" (AchievedDay). From the rooms' mic log through the MicHours port - the same rows as the hours of
     * the target - for every period type. It read users.monthly_days for a month (a counter the rooms bump at their own fixed 1 hour,
     * from a client-reported time on one path) and, for a shorter window, COUNT(days) of the log rows (rows, not days).
     */
    private function daysInPeriod(User $user, ?object $times): int
    {
        if (!$times) {
            return 0;
        }

        return \Modules\AgencyApp\Support\AchievedDay::countIn(
            app(\Modules\AgencyApp\Support\MicHours::class)->dailyHours((int) $user->id, $this->startDate, $this->endDate)
        );
    }

    /**
     * @param User $user
     * @returns ['uid', 'hnum', 'dnum'] or null
     * @return Model | null
     */
    /** set once per process: the warning below is one line per pass, not one per host */
    private static bool $warnedNoMicHours = false;

    private function getHostingHours(User $user): ?object
    {
        $hours = app(\Modules\AgencyApp\Support\MicHours::class);

        // A server without the voice rooms reads every host as having never been on a mic: the hours and the days shares of a target
        // are then NOT earned and the salary is written lower, with nothing to tell the operator why. Say so, loudly, once.
        if (! $hours->installed() && ! self::$warnedNoMicHours) {
            self::$warnedNoMicHours = true;
            Log::warning('HostEarningsService: the voice rooms are not installed - mic hours and days read as 0, so the hours/days share of every target is not earned and salaries are written without it');
        }

        $totals = $hours->windowTotals((int) $user->id, $this->startDate, $this->endDate);

        return $totals === null ? null : (object) $totals;
    }

    /**
     * The exchange rate and diamonds/hours/days weights this window's payout
     * is priced at.
     *
     * FROZEN once a row exists for the window and already carries a snapshot
     * (target_rate_diamonds_per_usd is not null): every later pass — the rest
     * of the month's sweeps, a switch back from the unit system, a reopen
     * after an agency change — reprices at exactly this rate/split, never at
     * whatever agency_target_diamonds_per_usd/hours/days hold by then. That is
     * what stops an exchange-rate or ratio edit made mid-window from being
     * applied retroactively to diamonds already banked in it (incident #6).
     *
     * LIVE for a row with no snapshot: either this window has no row yet (the
     * caller writes the snapshot onto the row it is about to create), or the
     * row predates this column and is left exactly as before — see the
     * migration's docblock. Nothing about an existing row's stored values
     * changes because of this method.
     */
    private function resolveRateAndWeights(?UserTargetEarning $userSalary): array
    {
        if ($userSalary !== null
            && $userSalary->target_rate_diamonds_per_usd !== null
            && (float) $userSalary->target_rate_diamonds_per_usd > 0) {
            return [
                (float) $userSalary->target_rate_diamonds_per_usd,
                [
                    'diamonds' => (float) $userSalary->share_diamonds_percent,
                    'hours' => (float) $userSalary->share_hours_percent,
                    'days' => (float) $userSalary->share_days_percent,
                ],
            ];
        }

        // THE SPLIT NO LONGER PRICES ANYTHING (owner 2026-11-11: absolute amounts; hours/days are
        // conditions). A split that does not sum to 100 - a fresh install with the three settings unset,
        // a panel drift - used to refuse every pass; it is recorded as zeros now (no snapshot is frozen
        // from it, see isSnapshotValid) and the pass goes on. The daily report keeps its own refusal.
        try {
            $weights = $this->regularTarget->resolveWeights();
        } catch (TargetEarningDistributionRatioMisconfigured) {
            $weights = ['diamonds' => 0.0, 'hours' => 0.0, 'days' => 0.0];
        }

        // the rate on the row is a record of the coin's price (Adam's P3 11-18), not the old target rate nothing writes any more
        return [\Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::recordedRate() ?? 0.0, $weights];
    }

    /**
     * Whether $rate/$weights are trustworthy enough to freeze onto a new
     * row's snapshot columns (target_rate_diamonds_per_usd / share_*_percent).
     *
     * A snapshot is FOREVER once written — resolveRateAndWeights() above
     * always prefers it over the live settings for the rest of this window's
     * life. Freezing a rate that only exists because
     * there is no coin price (TargetDiamondsRateService::recordedRate() is null: 0.0 here; the rate is a record of the coin's price, 11-18),
     * or a weight split that RegularTarget::resolveWeights() logged CRITICAL
     * for (drifted, does not sum to 100), pins that bad value permanently:
     * fixing the setting five minutes later no longer helps this row, because
     * the frozen column always wins. Writing null instead leaves the row
     * pricing at the LIVE rate/split on every later pass — exactly what a
     * row with no snapshot has always done — until a real value shows up.
     */
    private function isSnapshotValid(float $rate, array $weights): bool
    {
        // no coin price (0.0 from resolveRateAndWeights) is no rate to freeze
        return $rate > 0
            && ($weights['diamonds'] + $weights['hours'] + $weights['days']) == 100;
    }

    /**
     * @return float the host's USD for this pass ($t), for calculateRegularTarget
     *         to hand back as user_target_usd.
     */
    /**
     * The rate/weights this window prices at (frozen snapshot if $userSalary
     * carries one, live settings otherwise — see resolveRateAndWeights()),
     * and every figure derived from them. PURE: no read of any other table,
     * no write anywhere. Shared by updateSalaries() (the wallet-moving path,
     * under the row lock) and updateProgressOnly() (the read-only path, no
     * lock at all) so both price a window's tier identically — the only
     * difference between them is what happens to the numbers this returns.
     *
     * @return array{0:float,1:array,2:float,3:float,4:float,5:float,6:float}
     *         [$rate, $weights, $agency_usd, $app_profit_usd, $db_usd, $percentageAchieved, $t]
     */
    /**
     * THE ONE PRICING PATH (owner, 2026-11-11): the tier's absolute amounts
     * (TierAmounts), each party exactly what was typed, no percentage and no
     * app share. The hours/days of the tier are CONDITIONS, not a multiplier:
     * a host below either has not achieved the tier (share 0), a host at or
     * above both is paid 100%. A tier with no amounts (a row written under
     * the percentage model) pays nothing and is named in the log - there is
     * no fallback to usd%/agency_share/db_percentage.
     *
     * $rate and $weights are still resolved for the row's snapshot columns
     * (history, and the frozen-split guard other readers rely on); neither
     * prices anything here any more.
     */
    private function pricing(Model $target, $hours, $days, ?UserTargetEarning $userSalary): array
    {
        [$rate, $weights] = $this->resolveRateAndWeights($userSalary);

        $amounts = TierAmounts::of($target);

        if ($amounts === null) {
            Log::critical('HostEarningsService: a tier without dollar amounts prices nothing; re-enter the ladder with amounts', [
                'target_id' => $target->id,
                'diamonds' => $target->diamonds,
                'user_id' => $this->user->id,
            ]);

            return [$rate, $weights, 0.0, 0.0, 0.0, 0.0, 0.0];
        }

        $achieved = ((float) ($target->hours ?? 0) <= (float) $hours && (int) ($target->days ?? 0) <= (int) $days) ? 1.0 : 0.0;
        $bd = BdEntitlement::forAgency((int) $this->user->agency_id) ? $amounts['bd'] : '0';

        return [$rate, $weights, (float) $amounts['agency'], 0.0, (float) $bd, $achieved, (float) $amounts['host'] * $achieved];
    }

    public function calculateRegularTarget($month_received, User $user, ?float $raw_received = null): User
    {
        if ($user->agency_id != 0) {
            $target = $this->regularTarget->getTarget($month_received, $this->accrualInstant());
                // logger('month_received Achieved:', [$month_received]);
                // logger('target Achieved:', [$target]);

            if ($target) {


                $times = $this->getHostingHours($user);
                $hours = $times?->hnum ?? 0;
                $days = $this->daysInPeriod($user, $times);

                // Reels and moments left the target on 2026-09-07 (owner): they are
                // to be rewarded by a mechanism of their own rather than by weighting
                // a salary tier. Nothing is measured against a quota here any more, so
                // the progress payload the salary row carried is empty.
                $extras = [];

                // The rate and the diamonds/hours/days split are resolved and
                // possibly frozen INSIDE updateSalaries(), under the same row
                // lock the write happens under — see resolveRateAndWeights().
                // $t comes back from there rather than being computed here so
                // it is always priced at whatever this call actually wrote.
                $t = $this->updateSalaries($user, $hours, $target, $days, $month_received, $extras, $raw_received);
                $user->target_usd = $t;
            } else {

                $times = $this->getHostingHours($user);
                $hours = $times?->hnum ?? 0;
                $days = $this->daysInPeriod($user, $times);

                \DB::transaction(function () use ($user, $month_received, $raw_received, $hours, $days) {
                    // Keyed by the WINDOW, exactly as the achieved branch above
                    // is. Without period_type/period_start this lookup asks only
                    // for "an open row in this month", and under a sub-monthly
                    // period that is any earlier window of the same month: a host
                    // who hit a tier yesterday and takes one small gift today
                    // would have YESTERDAY's row found here and overwritten with
                    // agency_earning_usd = 0, earning_usd = 0 — a paid window erased by a
                    // quiet one. Under the default monthly period the added pair
                    // is a pure restatement of (month, year) — period_start is a
                    // function of that pair and the migration backfilled every
                    // existing row to it — so the selected row is unchanged.
                    $carry = $this->lockUserThenCarry($user);
                    $userSalary = $this->lockSalaryRowForWindow($user, (float) $month_received, $carry['diamonds']);

                    $data = [
                        'carried_diamonds' => $carry['diamonds'],
                        'agency_earning_usd' => 0,
                        'earning_usd' => 0,
                        'achieved_hours' => $hours ?? 0,
                        'achieved_days' => $days ?? 0,
                        'achieved_diamond' => $month_received,
                        'app_profit' => 0,
                        'bd_commission_usd' => 0,
                        'diamond' => $month_received . ' / ' . 0,
                        'target_diamonds' => 0,
                        'remaining_diamond' => ($month_received - 0),
                        'raw_diamond_received' => $raw_received,
                    ];

                    if ($userSalary) {
                        $userSalary->update($this->floorUnlessDiamondsFell($userSalary, $data, (float) $month_received, $raw_received));
                    } else {
                        // The window's first row, quiet or not, is where the
                        // snapshot is taken (see resolveRateAndWeights): once a
                        // host later crosses into a tier inside THIS SAME
                        // window, lockSalaryRowForWindow() finds this row
                        // again and updateSalaries() must reuse the rate/split
                        // it was born with, not whatever is live by then.
                        [$rate, $weights] = $this->resolveRateAndWeights(null);
                        $isValidSnapshot = $this->isSnapshotValid($rate, $weights);

                        UserTargetEarning::query()->create([
                            'user_id' => $user->id,
                            'month' => $this->month,
                            'year' => $this->year,
                            'period_type' => $this->periodType,
                            'period_start' => $this->startDate->format('Y-m-d'),
                            'period_end' => $this->endDate->format('Y-m-d'),
                            'user_agency_id' => $user->agency_id,
                            'is_finished' => 0,
                            'target_rate_diamonds_per_usd' => $isValidSnapshot ? $rate : null,
                            'share_diamonds_percent' => $isValidSnapshot ? $weights['diamonds'] : null,
                            'share_hours_percent' => $isValidSnapshot ? $weights['hours'] : null,
                            'share_days_percent' => $isValidSnapshot ? $weights['days'] : null,
                            ...$data
                        ]);
                    }
                });
            }
        }
        return $user;
    }
}
