<?php

namespace Modules\AgencyApp\Services\Earnings;

use App\Helpers\Common;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

class RegularTarget
{

    /**
     * The highest tier the ladder in force at $at prices, at or below $diamond.
     *
     * $at IS THE ACCRUAL INSTANT, NEVER THE READ INSTANT (voice-room/
     * meow-live-backend#154 step 3, Target::currentLadder()'s own contract).
     * HostEarningsService passes the same instant it freezes the exchange rate
     * and the diamonds/hours/days weights at - a live pass processing the
     * window it is standing in, or the window-close pass's anchor for the
     * window that just ended. Reading "now" here from a caller pricing a past
     * window would let a ladder edit made AFTER that window closed reprice it,
     * which is exactly incident #6/#125's shape one door over.
     *
     * WIRED 2026-09-23, after appgo:backfill-target-generation (cee8e2e6) closed
     * the gap that blocked this: currentLadder() used to return empty for
     * every generation_id = NULL row, which was every row on every install -
     * measured on this file's own history, reverted once already before the
     * backfill command existed. The guard migration now also refuses to
     * install with an ungenerationed row present, and a BEFORE INSERT trigger
     * refuses a new one - the backfill is no longer something a deploy order
     * can forget.
     *
     * currentLadder() ORDERS ASCENDING; the HIGHEST tier at or below $diamond
     * needs the reverse, which is this method's job, not that one's - see its
     * own docblock.
     */
    public function getTarget(int $diamond, ?CarbonInterface $at = null): Model|null
    {
        return app(\Modules\AgencyApp\Contracts\TargetLadder::class)->levels($at)
            ->where('diamonds', '<=', $diamond)
            ->last();
    }

    public function calculateUsdFromTarget(Model $target, float $hours, int $days): float
    {
        $usd = \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::getTargetUsd($target->diamonds, $target->usd);

        return $usd * $this->achievedShare($target, $hours, $days);
    }

    public function calculatePercentageAchieved(Model $target, float $hours, int $days): float
    {
        return $this->achievedShare($target, $hours, $days);
    }

    public function achievedShareAtRate(Model $target, float $hours, int $days, array $weights): float
    {
        return $this->achievedShareFromWeights($weights, $target, $hours, $days);
    }

    /**
     * The diamonds/hours/days weights as configured RIGHT NOW on the Salary
     * Distribution Ratio page (settings keys 'diamonds', 'hours', 'days').
     *
     * Owner, 2026-09-21: the page still validates a FIFTH and SIXTH field
     * (reels, moments) summing to 100 alongside these three
     * (AddTargetToJsonController::targetPercentage), but achievedShare() has
     * not read either since 2026-09-07 — so a save that legitimately passes
     * that check can still leave diamonds+hours+days short of 100 here (a
     * nonzero reels/moments occupies the difference). That gap is closed at
     * the save side by the same commit that added this method
     * (targetPercentage() now validates diamonds+hours+days directly), but a
     * value already sitting in `settings` from before that fix, or written by
     * any path other than that controller, would still reach here unchecked.
     *
     * THE GUARD WAS INVERTED (owner, 2026-09-23, step 4/6 of the
     * unified-earnings-engine plan). Logging CRITICAL and pricing on anyway
     * only ever protected an OVERSHOOT — achievedShareFromWeights()'s
     * min(1.0, ...) cap catches a total above 100 — while a total BELOW 100
     * (the drift a host actually notices, because it pays less) sailed
     * through paying every host on the drifted split for as long as the
     * settings row stayed wrong. "One bad settings row must not stop the
     * platform's payroll" is true for the sweep as a whole (it already
     * isolates one host's failure from the rest — UpdateUserSalaries::
     * calculateUserSalary()'s per-host try/catch, CRITICAL-logged and
     * reported by user id, exit code non-zero), so refusing THIS host's pass
     * loudly costs nothing that isolation does not already cover, and it is
     * exactly what stops the drift from quietly underpaying every open
     * window until someone happens to audit the settings page.
     */
    public function resolveWeights(): array
    {
        $diamonds = (int) Common::getSettingsValue('diamonds');
        $hours = (int) Common::getSettingsValue('hours');
        $days = (int) Common::getSettingsValue('days');

        $total = $diamonds + $hours + $days;

        if ($total !== 100) {
            Log::critical(
                'RegularTarget: diamonds+hours+days settings do not sum to 100 at calculation time; '
                . 'refusing to price this pass rather than paying on a drifted split.',
                ['diamonds' => $diamonds, 'hours' => $hours, 'days' => $days, 'total' => $total]
            );

            // A DEDICATED exception class, not a bare \DomainException
            // (second adversarial review, 2026-09-23): TargetGeneration::
            // booted() and UnitTargetPolicy's own immutability guards throw
            // plain \DomainException too, for an unrelated reason (an
            // insert-only row being changed) - a catch(\DomainException)
            // anywhere in this method's callers would surface either one to
            // a host as "the salary ratio is wrong". Still a \DomainException
            // itself (TargetEarningDistributionRatioMisconfigured extends it), so
            // every existing catch(\DomainException) keeps working.
            throw new TargetEarningDistributionRatioMisconfigured(
                "RegularTarget: diamonds+hours+days settings sum to {$total}, not 100 - "
                . 'the salary distribution ratio must be fixed on the panel before this pass can price anyone.'
            );
        }

        return ['diamonds' => $diamonds, 'hours' => $hours, 'days' => $days];
    }

    /**
     * The fraction of a tier's money the host has earned: the diamonds share
     * (already banked by reaching the tier at all) plus the hours share and the
     * days share, each paid when its requirement is met.
     *
     * The three shares are validated on the Salary Distribution Ratio page to
     * add up to 100, so meeting everything pays 1.0 of the tier.
     *
     * PERIOD RULE (owner, 2026-09-07, replacing his 2026-09-06 rule).
     *
     * The 09-06 rule waived hours and days entirely on a daily or weekly window
     * and counted them as MET, because a one-day window cannot satisfy a
     * monthly "20 days live" quota. That reasoning was right about the quota and
     * wrong about the fix: it handed a daily host two shares for doing nothing.
     *
     * The quota is now bounded by the window instead of waived: a daily target
     * cannot ask for more than 1 day, a weekly one more than 7, and so on, which
     * is enforced where the target is edited. Hours and days therefore APPLY ON
     * EVERY PERIOD and have to be actually earned - five hours inside a daily
     * window is a real, satisfiable requirement.
     *
     * Reels and moments were removed from the target on the same day: they are
     * to be rewarded through a mechanism of their own rather than by weighting a
     * salary tier.
     *
     * Both public methods route through here so the two can never answer
     * differently - they were two copies of this arithmetic, and the copies had
     * already drifted apart on their null-guards.
     */
    private function achievedShare(Model $target, float $hours, int $days): float
    {
        return $this->achievedShareFromWeights($this->resolveWeights(), $target, $hours, $days);
    }

    private function achievedShareFromWeights(array $weights, Model $target, float $hours, int $days): float
    {
        $per = $weights['diamonds'] / 100;

        if ($target->hours <= $hours) {
            $per += $weights['hours'] / 100;
        }

        if ($target->days <= $days) {
            $per += $weights['days'] / 100;
        }

        // Defense in depth, not the guard any more (owner, 2026-09-23):
        // resolveWeights() now refuses a LIVE split that does not sum to 100
        // before this method ever sees it, and a FROZEN snapshot is only ever
        // written when isSnapshotValid() already confirmed it sums to 100
        // (HostEarningsService::isSnapshotValid). So $weights reaching here
        // summing above 100 should be unreachable; the cap stays as the last
        // line against a row written before either guard existed.
        return min(1.0, $per);
    }

}
