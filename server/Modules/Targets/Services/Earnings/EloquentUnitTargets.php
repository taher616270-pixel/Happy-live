<?php

namespace Modules\Targets\Services\Earnings;

use Modules\Targets\Ports\UnitTargets;
use App\Models\User;
use DateTimeInterface;
use Modules\Targets\Entities\UnitTargetDiamondOffset;
use Modules\Targets\Entities\UnitTargetReturnedCarry;
use Modules\Targets\Jobs\AccrueUnitTargetDiamonds;

/** The unit target system answering the UnitTargets port. */
class EloquentUnitTargets implements UnitTargets
{
    public function isUnit(): bool
    {
        return UnitTargetSystem::isUnit();
    }

    public function current(): string
    {
        return UnitTargetSystem::current();
    }

    public function returnedCarry(int $userId, int $agencyId, DateTimeInterface $start, DateTimeInterface $end): int
    {
        return UnitTargetReturnedCarry::between($userId, $agencyId, $start, $end);
    }

    public function paidAsUnits(int $userId, int $agencyId, DateTimeInterface $start, DateTimeInterface $end): int
    {
        return UnitTargetDiamondOffset::between($userId, $agencyId, $start, $end);
    }

    public function hostStats(User $host): ?array
    {
        return $this->isUnit() ? app(UnitTargetStats::class)->forHost($host) : null;
    }

    /**
     * Hanging the unit counter off the same two calls that raise total_diamond_received and write the monthly_diamond_receives
     * bucket for every gift, from every surface - room, reel, moment, private - is what makes "every diamond the host receives
     * counts, from any source" true by construction rather than by a list of call sites somebody has to keep complete.
     *
     * Dispatched, never written inline: see AccrueUnitTargetDiamonds. Nothing at all happens while the app is on the tiered
     * system - not a query, not a job - so the switch being off is genuinely off.
     */
    public function accrueGift(User $receiver, int $totalCoins, ?int $sentAt): void
    {
        if ($totalCoins <= 0 || ! UnitTargetSystem::isUnit() || ! UnitTargetLedger::isEligible($receiver)) {
            return;
        }

        $epoch = UnitTargetLedger::currentEpoch();
        $accrualSentAt = $sentAt ?? now()->getTimestamp();

        // Guarded the same way and for the same reason as the IncreaseDiamondJob dispatch of the gift: this is on the same
        // afterCommit callback list as any caller's own notification callback, and a queue failure here must not starve one
        // registered after it.
        \App\Support\AfterCommit::guarded(function () use ($receiver, $totalCoins, $epoch, $accrualSentAt) {
            AccrueUnitTargetDiamonds::dispatch(
                (int) $receiver->id,
                (int) $receiver->agency_id,
                $totalCoins,
                $epoch,
                UnitTargetLedger::SOURCE_GIFT,
                null,
                // WHEN THE GIFT WAS SENT. The accrual's offset has to be dated by the gift, not by whichever minute the worker
                // picks the job up in - see AccrueUnitTargetDiamonds::$sentAt for the measured cost of getting that wrong
                // across a midnight.
                $accrualSentAt
            )->onQueue('increment-diamond');
        }, 'AccrueUnitTargetDiamonds dispatch failed after a committed gift', ['user_id' => $receiver->id]);
    }
}
