<?php

namespace Modules\AgencyApp\Services\Diamonds;

use Modules\Gifts\Support\GiftLedger\GiftLedger;
use Carbon\Carbon;

/**
 * Single, live source of truth for "how many diamonds did this user receive":
 * always SUM(gift_logs.giftPrice) for the receiver, never a side counter that
 * can drift from it (monthly_diamond_receives, total_diamond_received, ...).
 *
 * gift_logs.is_finished is intentionally never filtered here — it only marks
 * a sender as excluded from the agency "hero" leaderboard display
 * (HistoryAgencyResource::getTopSenders), not whether the gift itself was
 * real. Every row here represents diamonds that were actually received.
 *
 * gift_logs.agency_id is nullable (rows written before the column existed,
 * or for a receiver with no agency at send time) while every other place
 * that keys diamonds by agency (monthly_diamond_receives.agency_id, this
 * service's own $agencyId parameter) treats "no agency" as 0 — so agency
 * comparisons here go through COALESCE(agency_id, 0) to keep both sides on
 * the same "0 = no agency" convention.
 *
 * The rows are read through the GiftLedger port (council 10-12, option a): this class keeps the questions and the month
 * bounds, the gifts feature answers the sums. A base without the gifts feature receives 0 for every question.
 */
class DiamondReadService
{
    /**
     * Personal monthly total: every diamond this user received during the
     * month, across every agency they may have earned in — mirrors
     * User::getMonthlyDiamondReceived() but computed live from gift_logs.
     */
    public function personalMonthTotal(int $userId, int $month, int $year): int
    {
        [$start, $end] = $this->monthBoundsUtc($month, $year);

        return $this->ledger()->receivedTotal($userId, null, $start, $end);
    }

    /**
     * Agency-scoped monthly total: only diamonds received while tagged with
     * this agency — mirrors User::getMonthlyDiamondReceivedForAgency().
     */
    public function agencyMonthTotal(int $userId, int $agencyId, int $month, int $year): int
    {
        [$start, $end] = $this->monthBoundsUtc($month, $year);

        return $this->ledger()->receivedTotal($userId, $agencyId, $start, $end);
    }

    /**
     * Agency-scoped total over an ARBITRARY window — the same question
     * agencyMonthTotal() answers, asked of a period that is not a month.
     *
     * The agency target (تارجت الوكالات) runs on four windows now (daily,
     * weekly, 15 days, monthly) and monthly_diamond_receives cannot serve the
     * first three: it is keyed (user_id, agency_id, month, year) and has no
     * finer resolution than the month. The monthly window deliberately keeps
     * reading that counter, so this is only ever the sub-monthly path.
     *
     * Identical predicate to agencyMonthTotal() apart from the bounds, so the
     * two agree by construction whenever the window happens to be a month.
     */
    public function agencyWindowTotal(int $userId, int $agencyId, \DateTimeInterface $start, \DateTimeInterface $end): int
    {
        return $this->ledger()->receivedTotal($userId, $agencyId, $start, $end);
    }

    /**
     * Lifetime total: every diamond this user ever received, no month/agency
     * filter — mirrors users.total_diamond_received.
     */
    public function lifetimeTotal(int $userId): int
    {
        return $this->ledger()->receivedTotal($userId);
    }

    private function ledger(): GiftLedger
    {
        return app(GiftLedger::class);
    }

    /**
     * Month boundaries in UTC (see Carbon::startAndEndOfMonthUTC in
     * AppServiceProvider::defineCarbonMacros()).
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private function monthBoundsUtc(int $month, int $year): array
    {
        return Carbon::startAndEndOfMonthUTC($year, $month);
    }
}
