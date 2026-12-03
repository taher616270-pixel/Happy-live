<?php

namespace Modules\Wallet\Services\Ledger;

use Modules\Wallet\Enum\CoinLogType;
use Modules\Wallet\Helpers\UserCoinLogHelper;
use App\Models\User;
use App\Support\AfterCommit;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * THE way a feature takes a coin prize back from users.coin_balance : the counterpart of
 * CoinCredit for a reversal that is NOT a purchase (no idempotency key: the caller's own report row is the claim).
 * It is the event coin take-back moved as it was, so the two event reclaim paths keep their guarantees unchanged.
 *
 * A naive `$winner->coin_balance -= $amount; $winner->save()` reads the balance, subtracts in PHP and writes an absolute value
 * back under no lock. `users.coin_balance` has around twenty writers and most hold no lock either, so whatever committed in
 * between is erased - a gift landing mid-request is refunded, or the retraction itself disappears, and either way the
 * ledger row still reads as successful. Shared by ReportService and EventReportAction (twin reclaim paths) so both
 * stay guarded the same way instead of drifting apart again.
 *
 * The gate rides in the WHERE clause, so the affected-row count IS the balance check: MySQL computes the delta
 * against whatever the row actually holds, and no interleaving can drive the column below zero - it is SIGNED, so
 * nothing else would have stopped it.
 *
 * $logType writes the ledger line the grant itself already writes (UserCoinLogHelper::logByType with WEEKLY_STAR)
 * so the ledger reconciles with the balance instead of showing a credit with no matching reversal. "Before" is
 * derived as after + amount - the exact delta THIS statement applied - rather than a separate read, which would race
 * the decrement above (same pattern as MilestoneHelper::creditCoins).
 */
final class CoinReclaim
{
    /** @return bool false when the balance no longer covers the amount (nothing was taken, nothing logged) */
    public static function reclaim(User $winner, int $amount, CoinLogType $logType): bool
    {
        if ($amount < 1) {
            return true;
        }

        $reclaimed = User::query()
            ->whereKey($winner->id)
            ->where('coin_balance', '>=', $amount)
            ->decrement('coin_balance', $amount);

        if ($reclaimed === 0) {
            return false;
        }

        // Read back, not recomputed: the caller keeps using this model, and
        // syncOriginalAttribute stops a later save() writing the stale
        // absolute value back and undoing the statement above.
        $winner->coin_balance = (int) DB::table('users')->where('id', $winner->id)->value('coin_balance');
        $winner->syncOriginalAttribute('coin_balance');

        $logId = UserCoinLogHelper::logByType($winner->id, -$amount, $winner->coin_balance + $amount, $logType);
        CoinLedger::record(new LedgerEntry((int) $winner->id, -$amount, (int) $winner->coin_balance, $logType, null, $logId));

        // Deferred to after commit: both
        // callers wrap this in DB::transaction(). Busting the cache before
        // that commits lets a reader re-cache the pre-reclaim balance from a
        // snapshot that still shows the old row, and the read wins the
        // race - the same class of bug AfterCommit exists for elsewhere.
        $winnerId = $winner->id;
        $agencyId = $winner->agency_id;
        AfterCommit::guarded(function () use ($winnerId, $agencyId) {
            Cache::forget("data_user_{$winnerId}");

            if ($agencyId) {
                \App\Support\FeatureCalls::call('agency.clear_cache', null, $agencyId);
            }
        }, 'CoinReclaim::reclaim cache refresh failed after a committed reclaim', ['user_id' => $winnerId]);

        return true;
    }
}
