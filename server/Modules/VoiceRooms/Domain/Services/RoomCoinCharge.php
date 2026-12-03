<?php

namespace Modules\VoiceRooms\Domain\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Enum\UserCoinLogType;
use Modules\Wallet\Helpers\UserCoinLogHelper;

/**
 * The coin charge of the paid private comment: the debit and its ledger row in one transaction. Money: moved as it was, word for word.
 */
class RoomCoinCharge
{
    public function chargeCoins(User $user, int $amount, ?UserCoinLogType $type, string $refusal): void
    {
        if ($amount < 1) {
            return;
        }

        // voice-room/meow-live-backend#376: the debit and the ledger write
        // used to be two independent, separately-committed statements. If
        // UserCoinLogHelper::logByType() threw AFTER the raw UPDATE below had
        // already committed (a DB error writing user_coin_logs, or - for
        // types with a queue_job - a dispatch failure whose own synchronous
        // fallback also fails), the coins were already gone with no ledger
        // row and no way back. Wrapping both in one transaction makes the
        // debit and the ledger entry atomic: a throw from logByType() now
        // rolls the debit back too, so the balance is exactly what it was
        // before this call, not silently short. The insufficient-balance
        // throw below still works the same way it always did: nothing has
        // been written yet at that point, so its rollback is a no-op either
        // way - it is the THROW that matters here, never a bare `return`,
        // which DB::transaction() would treat as success and commit whatever
        // had already been written.
        $after = DB::transaction(function () use ($user, $amount, $type, $refusal) {
            $affected = DB::update(
                'UPDATE users
                    SET coin_balance = coin_balance - ?, updated_at = ?
                  WHERE id = ?
                    AND deleted_at IS NULL
                    AND coin_balance >= ?',
                [$amount, (new User)->freshTimestampString(), $user->id, $amount]
            );

            if ($affected === 0) {
                throw new \Exception($refusal);
            }

            // Read back, not recomputed, so the ledger's "before" is the
            // balance this charge actually came out of.
            $after = (int) DB::table('users')->where('id', $user->id)->value('coin_balance');

            if ($type !== null) {
                UserCoinLogHelper::logByType($user->id, -abs($amount), $after + $amount, $type);
            }

            return $after;
        });

        // The caller keeps using this model. syncOriginalAttribute stops a
        // later save() from writing the value back absolutely. Set only
        // after the transaction commits, so a rolled-back charge (the ledger
        // write threw) never leaves this in-memory model believing a debit
        // happened that the database just undid.
        $user->coin_balance = $after;
        $user->syncOriginalAttribute('coin_balance');

        Cache::forget("data_user_{$user->id}");

        if ($user->agency_id) {
            \App\Support\FeatureCalls::call('agency.clear_cache', null, $user->agency_id);
        }
    }
}
