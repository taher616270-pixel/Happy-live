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

class HostEarningsService
{
    // the agencies split, card 7: the engine's parts are traits of this one class (same state, same instance), each in its own file
    use HostDiamondWindow;
    use HostTargetCalculator;
    use HostSalaryRowWriter;
    use PaidFloorGuard;


    private RegularTarget $regularTarget;

    private \DateTime $startDate;
    private \DateTime $joinDate;

    private \DateTime $endDate;

    /** One of Modules\AgencyApp\Support\TargetPeriod::TYPES — monthly unless the panel says otherwise. */
    private string $periodType;

    /** The (month, year) the diamonds were read for, so the re-read under the row lock asks the same question. */
    private int $diamondsMonth;
    private int $diamondsYear;

    /**
     * @param CarbonInterface|null $anchor An instant INSIDE the window to work
     *        on, for a caller that cannot express it as a (month, year) — the
     *        window-close pass, whose whole job is the window that ended a
     *        moment ago while the clock already stands in the next one. Null
     *        (every existing caller) keeps the (month, year) resolution below,
     *        untouched.
     * @param string|null $periodTypeOverride THE PERIOD THE WINDOW ACTUALLY
     *        RAN ON, when it is not the live one (voice-room/
     *        meow-live-backend#214). The only caller is SettleTargetSystem
     *        Switch, settling a tiered window that predates a switch to
     *        units: by the time it runs, the live period no longer describes
     *        what that window ran under (see UnitTargetSystemChange.
     *        from_period). Null (every other caller) keeps reading
     *        AgencyTargetPeriod::type() live, exactly as before.
     */
    public function __construct(
        private User $user,
        private ?int $month = null,
        private ?int $year = null,
        private ?CarbonInterface $anchor = null,
        private ?string $periodTypeOverride = null
    ) {
        $now = Carbon::now();

        if (is_null($this->month) || is_null($this->year)) {
            $this->month = (int) $now->month;
            $this->year = (int) $now->year;
        } else {
            $this->month = (int) $this->month;
            $this->year = (int) $this->year;
        }

        $joinDate = UsersJoinedAgency::where('user_id', $user->id)
            ->where('agency_id', $user->agency_id)
            ->latest()
            ->value('join_date');

        $this->joinDate = Carbon::parse($joinDate);

        $this->periodType = $this->periodTypeOverride ?? AgencyTargetPeriod::type();

        // Under the default (monthly) period this resolves to exactly the
        // startOfMonth/endOfMonth pair this constructor has always produced,
        // for both branches above — which is why every existing salary row on
        // the five live databases keeps the window it already had.
        //
        // The anchor rule itself (the month we are standing in means the window
        // we are standing in; an earlier month means its last window) lives in
        // AgencyTargetPeriod::boundsForMonth(), because the host-center report
        // has to resolve the SAME window from the SAME (month, year) — two
        // copies of that rule would be two windows the day one of them moved.
        [$this->startDate, $this->endDate] = is_null($this->anchor)
            ? AgencyTargetPeriod::boundsForMonth($this->month, $this->year, $this->periodTypeOverride)
            : AgencyTargetPeriod::bounds($this->anchor, $this->periodTypeOverride);

        // The month every row of this window is written and looked up under is
        // the window's, never the clock's: a week that straddles a month end is
        // swept from both months and must resolve to the same row from both.
        [$this->month, $this->year] = AgencyTargetPeriod::filedMonth($this->startDate);

        $this->regularTarget = new RegularTarget();
    }

    /**
     * @param bool $underTheTieredRulesRegardless run even though the app is on
     *        the UNIT system. The only caller is SettleTargetSystemSwitch: the
     *        final pass over the windows that were open when the switch was
     *        flipped has to settle them under the rules they ran under, and by
     *        the time it runs the live system already says 'unit'.
     */
    public function calculateTarget($month = null, $year = null, bool $underTheTieredRulesRegardless = false)
    {
        // THE APP-WIDE SWITCH (voice-room/meow-live-backend#153/#154). The two
        // systems never run together: under the unit system a host is paid per
        // completed unit by UnitTargetLedger, and a tiered pass here would pay
        // the same diamonds a second time through the same salary row. The gate
        // is in this method and not only in the sweep because two callers reach
        // the engine directly (UserController, UserService) when a host joins
        // or changes agency.
        //
        // target_earning_needs_update is deliberately LEFT RAISED: it is the dirty bit
        // that brings the host back into the first sweep after a switch back to
        // tiered, carrying the diamonds received in between.
        if (! $underTheTieredRulesRegardless && \App\Support\FeatureCalls::call('unit_targets.is_unit', false)) {
            return;
        }

        $user           = $this->user;
        // Agency-scoped, not the personal cross-agency total: a host's salary
        // for THIS agency must only count diamonds earned in THIS agency.
        // Falling back to the period this instance was built for, never to
        // null: a null reaches getMonthlyDiamondReceivedForAgency() as "today",
        // which is a different month from the one being calculated the moment a
        // caller hands us a window instead of the current one. Every existing
        // caller either passes the same pair the constructor resolved or passes
        // nothing at all while standing in it, so this changes no live number.
        $this->diamondsMonth = (int) ($month ?? $this->month);
        $this->diamondsYear = (int) ($year ?? $this->year);
        $month_received = $this->diamondsInPeriod($user, $this->diamondsMonth, $this->diamondsYear);
        $raw_received = $this->rawDiamondsInPeriod($user, $this->diamondsMonth, $this->diamondsYear);
        // a host moved here inside the window goes on from what he had (owner 11-13): the other agencies' diamonds of the window are added;
        // read again under the lock before anything is written (updateSalaries / the quiet branch)
        $this->carriedDiamonds = $this->carry(false)['diamonds'];
        $month_received += $this->carriedDiamonds;
        $raw_received += $this->carriedDiamonds;

        $user = $this->calculateRegularTarget($month_received, $user, $raw_received);
        $user->target_earning_needs_update = false;
        $user->save();
    }

    /**
     * @param $month_received
     * @param User $user
     * @return User
     */
    /**
     * The instant the tier ladder is read AS OF (Target::currentLadder(),
     * voice-room/meow-live-backend#154 step 3) - the accrual instant, never
     * the read instant. $this->anchor is that instant for the window-close
     * pass (a window that ended a moment ago while the clock already stands
     * in the next one); every other caller stands inside the window it is
     * pricing right now, so "now" IS the accrual instant for it.
     */
    /** the other agencies' diamonds this pass added to the window's total (calculateTarget), checked again under the lock */
    private float $carriedDiamonds = 0.0;

    /** what a transfer carried into this window (HostTransferCarry), for the current agency of the host */
    private function carry(bool $lock): array
    {
        return HostTransferCarry::of((int) $this->user->id, (int) $this->user->agency_id, $this->periodType, $this->startDate->format('Y-m-d'), $lock);
    }

    /**
     * Inside the write's transaction: the user's row locked first (the order a transfer locks in), then his agency read again and the carry
     * read under the lock. A carry that moved since the total was worked out (a transfer or a confirm in between) gives the pass up, as a
     * consumed counter does: the next sweep prices it again.
     */
    private function lockUserThenCarry(User $user): array
    {
        $agencyNow = (int) User::query()->whereKey($user->id)->lockForUpdate()->value('agency_id');
        if ($agencyNow !== (int) $user->agency_id) {
            throw new DiamondsConsumedDuringEarningPass("Host {$user->id}: moved to another agency while this salary pass was running; left for the next sweep.");
        }
        $carry = $this->carry(true);
        if (abs($carry['diamonds'] - $this->carriedDiamonds) > 0.0001) {
            throw new DiamondsConsumedDuringEarningPass("Host {$user->id}: the carried diamonds changed while this salary pass was running; left for the next sweep.");
        }

        return $carry;
    }

    private function accrualInstant(): CarbonInterface
    {
        return $this->anchor ?? Carbon::now();
    }

}
