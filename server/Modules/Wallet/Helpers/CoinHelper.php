<?php

namespace Modules\Wallet\Helpers;


use App\Models\User;
use App\Services\Notifications\Notifier;
use Modules\Wallet\Entities\CoinLog;
use Modules\Wallet\Support\CoinLogOwners;
use Illuminate\Support\Facades\DB;

class CoinHelper
{
    /**
     * Claim + credit a pending coin_log atomically.
     *
     * The coin_log row is locked and its status re-read under the lock, so two
     * deliveries of the same gateway callback cannot both pass the "not paid"
     * check and double-credit the owner. Mirrors PaymentTrait::webhookPayment.
     *
     * Returns the credited owner, or false when there is nothing to credit
     * (already processed, no resolvable owner).
     *
     * @return \Illuminate\Database\Eloquent\Model|false the credited User, or the owner a feature credited (CoinLogOwners)
     */
    public static function applyCoinLog(CoinLog $coinLog)
    {
        $result = DB::transaction(function () use ($coinLog) {
            $locked = CoinLog::whereKey($coinLog->getKey())->lockForUpdate()->first();

            if (!$locked || (int) $locked->status === 1) {
                return false;
            }

            $owner = $locked->owner;

            if ($owner instanceof User) {
                $owner = User::whereKey($owner->getKey())->lockForUpdate()->first();
                if (!$owner) {
                    return false;
                }
                // the one coin writer (COALESCE for a NULL balance, new_gift, caches); the CoinLog row below is the ledger here
                if ((float) $locked->obtained_coins > 0) {
                    \Modules\Wallet\Services\Ledger\CoinCredit::add($owner, $locked->obtained_coins);
                }
            } elseif ($credit = CoinLogOwners::creditFor($owner)) {
                $owner = $credit($owner, $locked);
                if (!$owner) {
                    return false;
                }
            } else {
                return false;
            }

            $locked->update(['status' => 1]);

            return $owner;
        });

        if ($result instanceof User) {
            // the credit is committed above: a failing notice is logged and never undoes the recharge
            Notifier::sendSafely('wallet.recharge_succeeded', $result);
        }

        return $result;
    }
}
