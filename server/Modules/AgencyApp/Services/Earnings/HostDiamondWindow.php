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

/** the diamonds a host's window counts (the agencies split, card 7: moved verbatim out of HostEarningsService) */
trait HostDiamondWindow
{
    /**
     * The diamonds this host earned FOR THIS AGENCY inside the current period.
     *
     * MONTHLY reads monthly_diamond_receives through the same accessor it
     * always has, untouched, so not one live figure moves on the day the
     * period columns appear.
     *
     * SUB-MONTHLY cannot use it: monthly_diamond_receives is keyed
     * (user_id, agency_id, month, year) and carries no resolution finer than a
     * month, so it can answer "this month" and nothing shorter. Nor can a
     * baseline be taken against it the way the room target takes one against
     * rooms.target_lifetime_diamonds — a window that opened before the first
     * salary pass of that window has no recorded starting value to subtract.
     * The per-gift ledger is the only source with the resolution, and this
     * codebase already named it: DiamondReadService, "single, live source of
     * truth ... never a side counter that can drift from it".
     *
     * The two do not agree to the diamond, and the gap is the counter's.
     * Measured on a client, 2026-09-06, current month: SUM(gift_logs.giftPrice)
     * = 4,041,359,015,743 against the counter's 4,041,358,661,647 — the ledger
     * reads 354,096 higher (0.0000088%), spread over 15 hosts, with no column
     * (source_type, type, is_play) separating the extra rows. That is the
     * historical counter drift DiamondShadowCompareCommand exists to classify,
     * not something introduced here. Keeping monthly on the counter is what
     * makes turning the setting to monthly a true no-op.
     */
    private function diamondsInPeriod(User $user, $month, $year): float
    {
        return self::netDiamondsForWindow(
            $user,
            $this->periodType,
            (int) $month,
            (int) $year,
            $this->startDate,
            $this->endDate
        );
    }

    /** The raw, un-offset counter behind diamondsInPeriod() - see rawReceivedForWindow(). */
    private function rawDiamondsInPeriod(User $user, $month, $year): float
    {
        return self::rawReceivedForWindow(
            $user,
            $this->periodType,
            (int) $month,
            (int) $year,
            $this->startDate,
            $this->endDate
        );
    }

    /**
     * The diamonds this host has EARNED-AND-NOT-YET-ACCOUNTED-FOR this
     * window - the single shared answer to "how many diamonds does the
     * target engine see", used by the engine itself (diamondsInPeriod())
     * AND by every host-facing display of target progress
     * (AgencyService::hostCenterCard()'s achieved_diamonds/next-tier-
     * remaining, AgencyService::allTargets()'s per-tier achieved flag -
     * fifth adversarial review, third pass, 2026-09-24, HIGH-3: those two
     * used to read the raw counter directly, un-offset by either mechanism
     * below, so a host's own screen could say "tier reached, X left for the
     * next one" on diamonds the engine had already reset past - a real
     * promise the engine then paid nothing for).
     *
     * PUBLIC AND STATIC on purpose: AgencyService needs this for an
     * arbitrary (user, window) pair without constructing a full
     * HostEarningsService instance (which resolves join dates, builds a
     * RegularTarget, etc. - none of which this figure needs).
     *
     * TWO INDEPENDENT SOURCES subtract from the same shared raw counter, for
     * two different reasons - $alreadyPaidAsUnits (diamonds the UNIT engine
     * already turned into dollars) and $alreadyOffsetByLadderChange
     * (diamonds a LADDER EDIT already settled and closed under the old
     * ladder - owner's decision: "الفترة تتقفل ... والعدّاد يرجع صفر").
     * APPLIES TO EVERY PERIOD TYPE (corrected, same review, fourth pass):
     * a sub-monthly window has no persistent counter to zero, but its own
     * read (DiamondReadService::agencyWindowTotal()) is bounded to the WHOLE
     * window from its own start, so a ladder edit mid-window still needed an
     * offset to stop the fresh row it creates from re-summing the same
     * diamonds the closed row already priced - measured on fifteen_days,
     * zero new diamonds: $0.10 -> $0.85 -> $1.60 -> $2.35 across three
     * ordinary edits before this fix, the exact "0.10 -> 0.22 -> 0.40 ->
     * 0.72" shape a sixth review already proved was never a settlement.
     */
    /**
     * The raw counter itself, BEFORE either offset in netDiamondsForWindow()
     * below subtracts anything from it - what UserTargetEarning.raw_diamond_received
     * stores, and floorUnlessDiamondsFell() compares pass-to-pass to tell a
     * genuine drop in a host's own diamonds from a drop netDiamondsForWindow()
     * only shows because an offset consumed more of it than last time.
     */
    public static function rawReceivedForWindow(
        User $user,
        string $periodType,
        int $month,
        int $year,
        \DateTimeInterface $start,
        \DateTimeInterface $end,
        ?int $agencyId = null
    ): float {
        $agencyId ??= (int) ($user->agency_id ?? 0);

        return $periodType === TargetPeriod::MONTHLY
            ? (float) $user->getMonthlyDiamondReceivedForAgency($agencyId, $month, $year)
            : (float) app(DiamondReadService::class)->agencyWindowTotal(
                (int) $user->id,
                $agencyId,
                $start,
                $end
            );
    }

    public static function netDiamondsForWindow(
        User $user,
        string $periodType,
        int $month,
        int $year,
        \DateTimeInterface $start,
        \DateTimeInterface $end,
        ?int $agencyId = null
    ): float {
        $agencyId ??= (int) ($user->agency_id ?? 0);

        $received = self::rawReceivedForWindow($user, $periodType, $month, $year, $start, $end, $agencyId)
            // A CARRY RETURNED FROM THE UNIT SYSTEM, CREDITED TO THE DAY OF
            // THE RETURN (voice-room/meow-live-backend#214, owner's rule: the
            // remainder is never lost). See UnitTargetReturnedCarry and
            // UnitTargetLedger::returnUnpaidCarryToTheTieredEngine() - the
            // diamonds a switch back to tiered handed over never appear in
            // GiftLog or monthly_diamond_receives for THIS window (they were
            // received on whatever day the unit engine originally counted
            // them, not today), so they have to be added here explicitly
            // rather than fall out of the raw total on their own.
            + (float) \App\Support\FeatureCalls::call('unit_targets.returned_carry', 0, (int) $user->id, $agencyId, $start, $end);

        // DAY-GRAINED, SO PERIOD-AGNOSTIC (voice-room/meow-live-backend#214,
        // corrected 2026-09-24). This used to subtract only under MONTHLY,
        // back when the unit system was refused on any other period
        // (UnitTargetSystemChange::booted() before this fix) and so could
        // never leave an offset for a sub-monthly window to miss. The owner
        // removed that requirement - the level system may run weekly through
        // a switch to units and back - so a host who completed units DURING
        // a week now leaves unit_target_diamond_offsets rows dated inside
        // that same week, and the tiered engine's raw window total
        // (rawReceivedForWindow's sub-monthly branch reads GiftLog directly,
        // by date range, with no notion of which system was live) would
        // otherwise count those diamonds a second time the moment a weekly
        // window covering those days is scored. UnitTargetDiamondOffset::
        // between() is bounded by [$start, $end] exactly like the raw total
        // above, so this is correct at any period length, not only monthly.
        $alreadyPaidAsUnits = (float) \App\Support\FeatureCalls::call('unit_targets.paid_as_units', 0, (int) $user->id, $agencyId, $start, $end);

        $alreadyOffsetByLadderChange = (float) \Modules\AgencyApp\Entities\TargetLadderDiamondOffset::between(
            (int) $user->id,
            $agencyId,
            $start,
            $end
        );

        $alreadyAccountedFor = $alreadyPaidAsUnits + $alreadyOffsetByLadderChange;

        // NOTHING TO SUBTRACT, NOTHING TOUCHED. On every install that has never
        // turned the unit system on, never edited the ladder - and for every
        // host neither ever touched - the figure is returned exactly as it has
        // always been, NEGATIVE VALUES INCLUDED. A blanket max(0, ...) here
        // looked harmless and silently repaired a negative monthly counter,
        // which is a real corruption this codebase deliberately lets fail
        // loudly against the unsigned remaining_diamond column rather than
        // paper over (SalarySweepFailureIsNotSilentTest pins exactly that).
        if ($alreadyAccountedFor <= 0) {
            return $received;
        }

        // A COUNTER THAT IS ALREADY NEGATIVE STAYS NEGATIVE, for a host who has
        // been offset as much as for one who never has. Flooring at zero here
        // repaired the corruption for exactly the hosts these two mechanisms
        // touched - the narrowest possible version of the same mistake, and
        // the one hardest to notice, because the sweep would keep paying them
        // while the guard only fired for everybody else.
        if ($received < 0) {
            return $received;
        }

        // Floored only against the subtraction itself: what was already
        // accounted for can exceed this window's share of the counter (the
        // raw counter itself is never touched by either offset), and a window
        // owing negative diamonds is not a thing.
        $net = $received - $alreadyAccountedFor;

        // voice-room/meow-live-backend#90: TargetLadderDiamondOffset only
        // ever grows (TargetLadderCounterReset writes a positive correction
        // at ladder-edit time, never a negative one). If $received later
        // drops - a reversed gift is the only currently-plausible cause,
        // though none was found calling into the raw counter with a
        // negative value while this card was worked - $net goes negative and
        // the floor below silently hides it: the host is under-priced by
        // exactly the drop for the rest of this window, with no trace
        // anywhere that it happened. Logged here, not fixed at the source,
        // because #90 explicitly asks for a production measurement (how
        // often this actually fires) before deciding whether an automatic
        // correction is worth building at all.
        if ($net < 0) {
            Log::error('target_ladder_offset.negative_remaining_floored', [
                'user_id' => (int) $user->id,
                'agency_id' => $agencyId,
                'period_type' => $periodType,
                'window_start' => $start->format('Y-m-d'),
                'window_end' => $end->format('Y-m-d'),
                'received' => $received,
                'already_paid_as_units' => $alreadyPaidAsUnits,
                'already_offset_by_ladder_change' => $alreadyOffsetByLadderChange,
                'net_before_floor' => $net,
            ]);
        }

        return max(0.0, $net);
    }
}
