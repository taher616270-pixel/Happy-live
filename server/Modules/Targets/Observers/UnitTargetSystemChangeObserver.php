<?php

namespace Modules\Targets\Observers;

use Modules\Targets\Jobs\SettleTargetSystemSwitch;
use Modules\Targets\Entities\UnitTargetSystemChange;
use Modules\Targets\Services\Earnings\UnitTargetLedger;
use Modules\Targets\Services\Earnings\UnitTargetSystem;
use App\Support\AfterCommit;
use Illuminate\Support\Facades\Cache;

/**
 * A recorded flip of the target system is what opens and closes a count.
 *
 * TWO THINGS, AND THE ORDER MATTERS. The cached epoch is dropped IMMEDIATELY,
 * inside the same request, because every accrual dispatched from this moment on
 * has to carry the new number - a job stamped with the old one would be dropped
 * by the ledger and the host would lose those diamonds. The settlement of the
 * window that was open is queued afterCommit, because it recalculates and
 * closes money rows and must not run against a switch that has not committed.
 */
class UnitTargetSystemChangeObserver
{
    public function created(UnitTargetSystemChange $change): void
    {
        // The write this process must not read a stale answer after.
        Cache::forget(UnitTargetLedger::EPOCH_CACHE_KEY);

        // AND AGAIN AFTER THE COMMIT, because the forget above happens INSIDE
        // the switch transaction: any other process reading currentEpoch() in
        // the window between it and the commit recomputes the PRE-COMMIT answer
        // and, since the value is remembered for ever, pins it - so a later
        // unit -> tiered -> unit round trip would never reset a single counter.
        // Primed rather than merely dropped
        // when a count is being opened: the id is known, it is committed by the
        // time this runs, and priming leaves no window at all.
        $id = (int) $change->id;
        $opensACount = $change->to_system === UnitTargetSystem::UNIT;

        // GUARDED (measured): DatabaseTransactionRecord::
        // executeCallbacks() runs every afterCommit callback registered on
        // this commit through one bare foreach with NO try/catch - the cache
        // callback and the settlement dispatch below are on the SAME list.
        // The cache driver is redis (config/cache.php, .env.example), so a
        // Redis blip here throws for real: measured without this guard, the
        // switch row still commits, the epoch cache is left stale forever
        // (Cache::forever() below never runs), AND the dispatch() call after
        // it in this same list never executes either - the settlement job is
        // never queued, the open window is never closed, and the admin sees
        // a failure on a switch that actually succeeded. AfterCommit::
        // guarded() is the one place in this codebase allowed to swallow
        // what a post-commit callback throws (see its own docblock) - this
        // is unified onto it rather than a second, local try/catch.
        AfterCommit::guarded(function () use ($id, $opensACount) {
            Cache::forget(UnitTargetLedger::EPOCH_CACHE_KEY);

            if ($opensACount) {
                Cache::forever(UnitTargetLedger::EPOCH_CACHE_KEY, $id);
            }
        }, 'UnitTargetSystemChangeObserver: epoch cache callback failed after a system-switch commit', [
            'change_id' => $id,
            'opens_a_count' => $opensACount,
        ]);

        SettleTargetSystemSwitch::dispatch($id)
            ->afterCommit()
            ->onQueue('wallet');
    }
}
