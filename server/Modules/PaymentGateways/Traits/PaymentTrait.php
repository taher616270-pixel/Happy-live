<?php

namespace Modules\PaymentGateways\Traits;

use Modules\Wallet\Enum\UserCoinLogType;
use Modules\Wallet\Exceptions\BalanceCeilingExceeded;
use Modules\PaymentGateways\Exceptions\PaymentNothingToCreditException;
use Modules\PaymentGateways\Exceptions\PaymentOwnerMissingException;
use Modules\PaymentGateways\Services\HeldOrderDelivery;
use Modules\Wallet\Services\Ledger\CoinCredit;
use Modules\PaymentGateways\Entities\Coin;
use Modules\PaymentGateways\Entities\ShippingAgency;
use App\Models\User;
use Modules\Wallet\Entities\CoinLog;
use Modules\Wallet\Support\ChargeTotal;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;


trait PaymentTrait
{

    /**
     * @param $orderId
     * @param mixed $productId
     * @param int|string|null $userId
     * @param $type = null
     * @param bool $testPurchase a purchase the store took no money for (a Google Play license test the admin allows): the coins are delivered as
     *                           UserCoinLogType::TEST_PURCHASE (no recharge: no CoinsRecharged, no medal, no charge event), the row says it was a test
     *                           and was paid nothing, and neither the charge total nor the invitation commission counts it
     * @return false|CoinLog
     */
    public function makePayment($orderId, mixed $productId, int|string|null $userId, $type = null, ?string $packOf = null, ?int $pinnedCoins = null, mixed $pinnedUsd = null, bool $deferHold = false, bool $testPurchase = false): false | CoinLog
    {
        if ($userId === null) return false;

        // trx carries the unique index, but MySQL allows multiple NULLs under it,
        // so a null/empty gateway reference would slip past the idempotency claim
        // and could be credited more than once. Reject it explicitly.
        if ($orderId === null || $orderId === '') return false;

        $coins = Coin::find($productId);
        if (!$coins) return false;

        // a receipt names its pack by id: the pack must be a user pack of the gateway that verified it, not another gateway's or an agency's
        if ($packOf !== null) {
            $pack = $coins->paymentCoin;
            if (! $pack || $pack->type !== $packOf || $pack->package_type !== 'user') return false;
        }

        // The coin_log is the idempotency claim: its trx column carries a unique
        // index, so a second delivery of the same gateway reference collides on
        // insert (1062) and credits nothing. Claim + credit run in one locked
        // transaction so a concurrent replay can never read a stale "not paid"
        // state and double-mint.
        try {
            // what the buyer was quoted when the order was made wins over the package as it reads now: an edited package changes the next order, not this one
            $coinsToCredit = $pinnedCoins ?? $coins->coin;
            $usdPaid = $testPurchase ? 0 : ($pinnedUsd ?? $coins->usd ?? 0);

            $data = DB::transaction(function () use ($orderId, $userId, $type, $coinsToCredit, $usdPaid, $testPurchase) {
                // an order that was kept pending because its coins would pass the largest balance (see below) is delivered by the next
                // delivery of the same reference: it takes that row over instead of colliding with it. Any other row of the reference is a paid or foreign one.
                // looked up WITHOUT a lock first: a locking read of a reference that has no row takes a gap lock on the unique index, and two
                // deliveries of one new reference would then deadlock on their inserts instead of the second one meeting the 1062 below
                $held = CoinLog::where('trx', $orderId)->first();
                if ($held) {
                    $held = CoinLog::whereKey($held->getKey())->lockForUpdate()->first();
                }
                if ($held) {
                    // a test purchase never takes over a held paid order (nor is one held: google_pay is never held)
                    if ($testPurchase || ! $this->isHeldForCeiling($held) || (int) $held->user_id !== (int) $userId || $held->method !== $type) {
                        return false;
                    }
                    $held->update(['status' => 1, 'pending_reason' => null]);
                    $coinLog = $held;
                    $coinsToCredit = (int) $held->obtained_coins;
                } else {
                    $coinLog = CoinLog::create([
                        "obtained_coins" => $coinsToCredit,
                        "user_id"        => $userId,
                        'user_type'      => User::class,
                        'method'         => $type,
                        'donor_id'       => 0,
                        'donor_type'     => 0,
                        'status'         => 1,
                        'trx'            => $orderId,
                        'paid_usd'       => $usdPaid,
                    ] + ($testPurchase ? ['is_test' => 1] : []));
                }

                $user = User::whereKey($userId)->lockForUpdate()->first();
                if (!$user) {
                    // No owner to credit; abort the whole claim so the reference
                    // stays replayable once the account exists.
                    throw new PaymentOwnerMissingException();
                }

                // the one coin writer (CoinCredit): an atomic increment, the ledger line and the claim of its key in the same transaction.
                // The key is the order's own id, so one order is one ledger line however many times it is delivered.
                if ($testPurchase) {
                    // the same one-line-per-order key as a paid order; nothing that counts a recharge (the charge total, the commission) runs
                    CoinCredit::credit($user, $coinsToCredit, UserCoinLogType::TEST_PURCHASE, null, 'gateway:' . $coinLog->getKey());

                    return $coinLog;
                }
                CoinCredit::credit($user, $coinsToCredit, UserCoinLogType::PAYMENT, null, 'gateway:' . $coinLog->getKey());
                ChargeTotal::add($user->id, $coinsToCredit);
                // real money came in (owner 11-16): the inviter's commission, once the claim above has committed; a failure is logged and never undoes the payment
                \App\Support\AfterCommit::guarded(function () use ($user, $coinsToCredit) {
                    app(\Modules\Wallet\Support\Recharge\RechargeCommission::class)->book((int) $user->id, $coinsToCredit, 0, \Modules\Wallet\Support\Recharge\RechargeCommission::SOURCE_GATEWAY);
                }, 'gateway payment: the invitation commission failed after a committed payment', ['user_id' => $user->id, 'coins' => $coinsToCredit]);

                return $coinLog;
            });
        } catch (PaymentOwnerMissingException $e) {
            return false;
        } catch (BalanceCeilingExceeded $e) {
            // the money was taken and the credit was refused (rolled back with its claim): keep the order as a pending row with the reason,
            // tell the staff, and answer "not credited" so the gateway/app delivers it again; it is delivered once the balance can take the coins
            if (in_array((string) $type, self::NEVER_HELD_METHODS, true)) {
                // nothing is held for this gateway: the app leaves the purchase unacknowledged (422) and the store refunds the buyer by itself
                Log::warning('Paid purchase refused: the coins would pass the largest balance; nothing is held, the store refunds it', ['user_id' => $userId, 'method' => $type]);

                return false;
            }
            if ($deferHold) {
                // the caller holds a transaction that it rolls back when this returns false: a row written now would go with it, so the hold is written by flushDeferredHold() after the rollback
                $this->deferredHold = [(string) $orderId, (int) $userId, (string) $type, (int) $coinsToCredit, $usdPaid];

                return false;
            }
            $this->holdForCeiling((string) $orderId, (int) $userId, (string) $type, (int) $coinsToCredit, $usdPaid);

            return false;
        } catch (QueryException $e) {
            // Duplicate gateway reference (unique trx) => already credited.
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                return false;
            }
            throw $e;
        }

        return $data;
    }

    /**
     * @param string|int      $orderId coin_log id (or trx, via the fallback)
     * @param string|string[]|null $method gateway method(s) allowed to settle it
     */
    public function webhookPayment($orderId, $method = null, $newTrx = null): JsonResponse
    {

        info('in trait');
        if ($method === 'paypal'){
            info('in paypal');
            $coinLog = $this->findCoinLogTrx($orderId, $method);
        } else {
            // First attempt: find by coinlog id
            $coinLog = $this->findCoinLog($orderId, $method);
            // Fallback: find by trx if id doesn't exist (UTD generates orderId as trx)
            if (!$coinLog) {
                info('webhookPayment: fallback to trx lookup for orderId', ['orderId' => $orderId, 'method' => $method]);
                $coinLog = $this->findCoinLogTrx($orderId, $method);
            }
        }

        info($coinLog);
        if (!$coinLog) {
            return $this->transactionNotFoundResponse();
        }

        // Claim + credit atomically. The coin_log row is locked and its status
        // re-read under the lock, so two concurrent callbacks for the same order
        // cannot both pass the "not processed" check and double-credit.
        try {
            $credited = DB::transaction(function () use ($coinLog, $newTrx) {
            $locked = CoinLog::whereKey($coinLog->getKey())->lockForUpdate()->first();

            if (!$locked || $this->isAlreadyProcessed($locked)) {
                return false;
            }

            $this->updateCoinLogAsPaid($locked, $newTrx);
            $this->resolveCoinLogOwner($locked);

            return true;
            });
        } catch (BalanceCeilingExceeded $e) {
            // rolled back with the transaction: the order is still pending; it says why and the staff are told; the gateway's next delivery delivers it
            $this->holdForCeiling(null, (int) $coinLog->user_id, (string) $coinLog->method, (int) $coinLog->obtained_coins, $coinLog->paid_usd, $coinLog);

            return response()->json([
                'status' => 'failed',
                'reason' => 'Balance ceiling: the order is kept pending',
            ]);
        } catch (PaymentOwnerMissingException $e) {
            // Rolled back with the transaction: the order stays pending (status 0) and replayable. The gateway sees a 200 and stops retrying, so the
            // order says why (pending_reason = owner_missing): it is on the held orders screen for the staff, who refund it or deliver it by hand. No coin moves here.
            if (! $e instanceof PaymentNothingToCreditException) {
                $this->holdForMissingOwner($coinLog);
            }
            Log::critical('Paid gateway callback with no owner to credit', [
                'coin_log_id'    => $coinLog->getKey(),
                'method'         => $coinLog->method,
                'obtained_coins' => $coinLog->obtained_coins,
            ]);

            return $this->ownerNotFoundResponse();
        }

        if (!$credited) {
            return $this->alreadyProcessedResponse();
        }

        return $this->finalizeResponse($coinLog);
    }

    /** the store refunds what it could not deliver (Google Play): no row is kept for these, the app's purchase stays unacknowledged */
    public const NEVER_HELD_METHODS = ['google_pay'];

    private ?array $deferredHold = null;

    /** writes the hold a makePayment(deferHold: true) postponed; call it after the caller's transaction has rolled back (a call with nothing postponed does nothing) */
    private function flushDeferredHold(): void
    {
        $hold = $this->deferredHold;
        $this->deferredHold = null;
        if ($hold !== null) {
            $this->holdForCeiling(...$hold);
        }
    }

    public const PENDING_CEILING = \Modules\PaymentGateways\Services\HeldOrderDelivery::REASON;

    private function isHeldForCeiling(CoinLog $log): bool
    {
        return (int) $log->status === 0 && $log->pending_reason === self::PENDING_CEILING;
    }

    /**
     * Money came in and the coins cannot be added (the balance would pass the largest one): the order stays pending (status 0) with the reason,
     * never marked paid and never dropped; the staff are told once (the first time the reason is written). $log is the order's own row (a
     * callback of an existing order); without it the row is made from the receipt that had no row yet. A failure here is logged: it never changes the answer.
     */
    private function holdForCeiling(?string $trx, int $userId, string $method, int $coins, mixed $usd, ?CoinLog $log = null): void
    {
        try {
            $first = true;
            if ($log) {
                $first = $log->pending_reason !== self::PENDING_CEILING;
                CoinLog::whereKey($log->getKey())->where('status', 0)->update(['pending_reason' => self::PENDING_CEILING]);
            } elseif (! CoinLog::where('trx', $trx)->exists()) {
                CoinLog::create([
                    'obtained_coins' => $coins,
                    'user_id' => $userId,
                    'user_type' => User::class,
                    'method' => $method,
                    'donor_id' => 0,
                    'donor_type' => 0,
                    'status' => 0,
                    'trx' => $trx,
                    'paid_usd' => $usd,
                    'pending_reason' => self::PENDING_CEILING,
                ]);
            } else {
                $first = false;
            }
            Log::critical('Paid order kept pending: the coins would pass the largest balance', ['user_id' => $userId, 'method' => $method, 'coins' => $coins, 'trx' => $trx ?? $log?->trx]);
            if ($first) {
                \App\Services\Notifications\Notifier::sendSafely('payment_gateways.payment_held_balance_ceiling', 'admins', [
                    'user' => (string) $userId,
                    'amount' => number_format($coins),
                    'method' => $method,
                ]);
            }
        } catch (\Throwable $e) {
            Log::error('Paid order kept pending: writing the reason failed', ['user_id' => $userId, 'method' => $method, 'trx' => $trx ?? $log?->trx, 'class' => get_class($e)]);
        }
    }

    /** a paid order whose owner is gone (a deleted agency or user): written after the callback rolled back, never inside it; a failure is logged and never changes the answer */
    private function holdForMissingOwner(CoinLog $log): void
    {
        try {
            CoinLog::whereKey($log->getKey())->where('status', 0)->update(['pending_reason' => HeldOrderDelivery::REASON_OWNER_MISSING]);
        } catch (\Throwable $e) {
            Log::error('Paid order of a missing owner: writing the reason failed', ['coin_log_id' => $log->getKey(), 'class' => get_class($e)]);
        }
    }

    private function findCoinLog($orderId, $method = null): ?CoinLog
    {
        return $this->scopeToMethod(CoinLog::where('id', $orderId), $method)->first();
    }

    private function findCoinLogTrx($orderId, $method = null): ?CoinLog
    {
        return $this->scopeToMethod(CoinLog::where('trx', $orderId), $method)->first();
    }

    /**
     * Restrict a coin_log lookup to the gateway that is calling back, so one
     * gateway's callback can never settle another gateway's pending order.
     * Accepts an array for gateways that write more than one method value
     * (Stripe: 'card' and 'strip').
     */
    private function scopeToMethod($query, $method)
    {
        if ($method == null) {
            return $query;
        }

        return is_array($method)
            ? $query->whereIn('method', $method)
            : $query->where('method', $method);
    }

    private function isAlreadyProcessed(CoinLog $coinLog): bool
    {
        return $coinLog->status == 1;
    }

    private function updateCoinLogAsPaid(CoinLog $coinLog, $newTrx = null): void
    {
        $coinLog->update(['status' => 1, 'pending_reason' => null]);

        if ($newTrx){
            $coinLog->update(['trx' => $newTrx]);
        }
    }

    private function resolveCoinLogOwner(CoinLog $coinLog)
    {
        try {
            $owner = $coinLog->owner;
        } catch (\Error $e) {
            // user_type names a class that does not exist (legacy/garbage row).
            throw new PaymentOwnerMissingException();
        }

        if (!$owner || !$owner->exists) {
            throw new PaymentOwnerMissingException();
        }

        if ($owner instanceof User) {
            return $this->processUserPayment($owner, $coinLog);
        }

        if ($owner instanceof ShippingAgency) {
            return $this->processAgencyPayment($owner, $coinLog);
        }

        throw new PaymentOwnerMissingException();
    }

    private function processUserPayment(User $user, CoinLog $coinLog): void
    {
        $user = User::whereKey($user->getKey())->lockForUpdate()->first();

        if (!$user) {
            throw new PaymentOwnerMissingException();
        }

        // nothing to credit is not a payment: the order stays open (the caller logs it) instead of being marked paid for nothing
        if ((float) $coinLog->obtained_coins <= 0) {
            throw new PaymentNothingToCreditException();
        }

        CoinCredit::credit($user, $coinLog->obtained_coins, UserCoinLogType::PAYMENT, null, 'gateway:' . $coinLog->getKey());

        ChargeTotal::add($user->id, $coinLog->obtained_coins);

        // real money came in (owner 11-16): see makePayment above
        \App\Support\AfterCommit::guarded(function () use ($user, $coinLog) {
            app(\Modules\Wallet\Support\Recharge\RechargeCommission::class)->book((int) $user->id, $coinLog->obtained_coins, 0, \Modules\Wallet\Support\Recharge\RechargeCommission::SOURCE_GATEWAY);
        }, 'gateway payment: the invitation commission failed after a committed payment', ['user_id' => $user->id, 'coins' => $coinLog->obtained_coins]);

    }

    private function processAgencyPayment(ShippingAgency $agency, CoinLog $coinLog): void
    {
        // the shipping agency is credited by the money engine through the same registered owner as the coin_logs claim; this runs
        // inside the callback's transaction with the coin_logs row already locked. Nothing credited (not a live shipping agency) is an
        // error here, not a silent skip: it rolls the whole callback back, so the log is not left "paid" without its coins.
        $credit = \Modules\Wallet\Support\CoinLogOwners::creditFor($agency);
        if ($credit === null) {
            throw new PaymentOwnerMissingException();
        }
        if ($credit($agency, $coinLog) === false) {
            // a live agency's order paid with 0 coins is refused by the seam too (money taken, nothing to credit): the owner is there, so it is not an owner problem
            throw (int) $coinLog->obtained_coins === 0 ? new PaymentNothingToCreditException() : new PaymentOwnerMissingException();
        }
    }

    private function ownerNotFoundResponse()
    {
        return response()->json([
            'status' => 'failed',
            'reason' => 'Payment owner not found',
        ]);
    }

    private function transactionNotFoundResponse()
    {
        return response()->json([
            'status' => 'failed',
            'reason' => 'Transaction not found',
        ]);
    }

    private function alreadyProcessedResponse()
    {
        return response()->json([
            'status' => 'failed',
            'reason' => 'Transaction already processed',
        ]);
    }

    private function finalizeResponse(CoinLog $coinLog)
    {
        return response()->json([
            'status'  => true,
            'trx'     => $coinLog->trx,
            'message' => 'Transaction completed successfully.',
        ]);
    }


}
