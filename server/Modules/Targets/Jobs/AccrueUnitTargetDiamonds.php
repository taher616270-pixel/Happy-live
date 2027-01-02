<?php

namespace Modules\Targets\Jobs;

use Modules\Targets\Services\Earnings\UnitTargetLedger;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Counts one receipt of diamonds toward a host's unit counter, and pays every
 * unit it completes.
 *
 * WHY A JOB, AND WHY afterCommit. The payout writes a user_target_earnings row, and
 * UserEarningsObserver dispatches the wallet credit the moment that row is
 * written. Done inside the gift's own transaction, a rollback after that point
 * would leave a wallet credit queued for a row that never existed - and it
 * would add two more locks to the hottest path in the app. Dispatched after the
 * commit, the accrual runs in a transaction of its own against diamonds that
 * are already final.
 *
 * The epoch is stamped AT DISPATCH. A job queued before the admin switched the
 * system and executed after it carries the closed count's number, and
 * UnitTargetLedger drops it - which is the owner's "nothing from before the
 * switch counts", decided by an id instead of by comparing two clocks.
 */
class AccrueUnitTargetDiamonds implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;

    public $backoff = [30, 60, 120];

    /**
     * The identity of THIS accrual, minted once here and carried in the job
     * payload - so every delivery of this job carries the same value and the
     * second one is dropped by UnitTargetLedger::claimReceipt(). Not a gift id:
     * neither of the two call sites has one (UpdateUserWhenSendGift::update()
     * takes an amount and a receiver), and a uid minted at dispatch is the
     * same device UserEarningsObserver already uses for the wallet credit.
     */
    private string $accrualKey = '';

    /**
     * WHEN THE GIFT WAS SENT, in unix seconds - not when this job runs.
     *
     * The offset this accrual writes has to be dated by the same instant the
     * diamonds themselves are dated by: gift_logs.created_at for
     * DiamondReadService, and the $sentAt that incrementMonthlyDiamondBatch
     * books the monthly bucket with. This job is queued afterCommit on a queue
     * with retry_after 300 and backoff 30/60/120, so worker time and gift time
     * routinely fall on opposite sides of a day - and of a month. Measured: a
     * gift at 23:59:58 accrued at 00:00:03 put the offset on the NEXT day, so
     * the day of the gift paid its tier again on top of the unit, and the next
     * day scored zero for a real day's work.
     *
     * Class-level default (not promoted) so a job serialized before this field
     * existed unserializes with null and falls back, exactly as
     * IncreaseDiamondJob::$sentAt does for the same reason.
     */
    public ?int $sentAt = null;

    public function __construct(
        private int $userId,
        private int $agencyId,
        private int $diamonds,
        private int $epoch,
        private string $sourceType = UnitTargetLedger::SOURCE_GIFT,
        private ?int $sourceId = null,
        ?int $sentAt = null
    ) {
        $this->accrualKey = (string) Str::uuid();
        $this->sentAt = $sentAt;
    }

    public function handle(UnitTargetLedger $ledger): void
    {
        $ledger->accrue(
            $this->userId,
            $this->agencyId,
            $this->diamonds,
            $this->epoch,
            $this->sourceType,
            $this->sourceId,
            $this->accrualKey(),
            $this->sentAt
        );
    }

    /**
     * The key this delivery will be deduplicated on - the one it carries, or
     * the one derived from its payload when it predates the field.
     *
     * Public because unit-target:prune-accruals has to know which receipts
     * belong to jobs that can still be replayed out of failed_jobs, and
     * reaching into a private property with reflection to find out is a
     * coupling that breaks silently.
     */
    public function accrualKey(): string
    {
        return $this->accrualKey !== '' ? $this->accrualKey : $this->keyForAPayloadThatCarriesNone();
    }

    /**
     * The key for a job whose payload predates the key.
     *
     * SerializesModels serialises the properties that are SET, so a job queued
     * by the previous deploy unserialises with this property absent - and a
     * typed property with no default cannot even be READ: "must not be accessed
     * before initialization", thrown inside handle() and again inside failed(),
     * so the Log::critical that says a host was not credited never got written
     * either. The default above is what fixes
     * that; this is what such a job is deduplicated on.
     *
     * Derived from the payload, so the two deliveries of ONE old job agree.
     * The cost is that two genuinely distinct gifts of identical size to the
     * same host in the same count would be taken for one delivery and the
     * second dropped - which is the right way round: at most one gift
     * undercounted, for jobs that can only exist inside the single deploy
     * window that introduced the key, against paying a host twice.
     */
    private function keyForAPayloadThatCarriesNone(): string
    {
        return 'legacy:' . sha1(implode(':', [
            $this->userId,
            $this->agencyId,
            $this->diamonds,
            $this->epoch,
            $this->sourceType,
            $this->sourceId ?? '',
        ]));
    }

    public function failed(\Throwable $exception): void
    {
        // A lost accrual is diamonds the host earned and will never be paid
        // for, and nothing downstream re-derives it: the counter is a running
        // total, not a re-readable sum. It has to be loud.
        Log::critical('AccrueUnitTargetDiamonds permanently failed: a host was not credited for received diamonds', [
            'user_id' => $this->userId,
            'agency_id' => $this->agencyId,
            'diamonds' => $this->diamonds,
            'epoch' => $this->epoch,
            'source' => $this->sourceType . ':' . ($this->sourceId ?? '-'),
            'accrual_key' => $this->accrualKey !== '' ? $this->accrualKey : '(none: a payload from before the key)',
            'error' => $exception->getMessage(),
        ]);
    }
}
