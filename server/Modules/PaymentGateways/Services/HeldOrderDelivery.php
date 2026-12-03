<?php

namespace Modules\PaymentGateways\Services;

use App\Models\User;
use App\Services\Notifications\Notifier;
use App\Support\AfterCommit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\PaymentGateways\Traits\PaymentTrait;
use Modules\Wallet\Entities\CoinLog;
use Throwable;

/**
 * The staff's way to deliver an order that was paid but kept pending because its coins would have passed the largest balance
 * (coin_logs.pending_reason = balance_ceiling, see PaymentTrait::holdForCeiling). It is the gateway's own callback path again
 * (webhookPayment: the row locked, the claim, the one coin writer with its idempotent key), never a second way to add coins, and the
 * only input is the id of the held row: the coins and the buyer are the ones the order was made with.
 *
 * Every press leaves one row in the trail (f_payment_gateways__held_order_log), written inside the same transaction as the credit and under the
 * same row lock: the credit and its row stand or fall together. A press that throws leaves its row after the rollback (best effort), as FAILED.
 * The buyer is told after the commit.
 */
class HeldOrderDelivery
{
    /** coin_logs.pending_reason of an order kept pending because its coins would pass the largest balance (written by PaymentTrait::holdForCeiling) */
    public const REASON = 'balance_ceiling';

    /** coin_logs.pending_reason of an order the gateway confirmed paid whose owner (the shipping agency or the user) no longer exists (written by PaymentTrait::holdForMissingOwner): the staff refund it or deliver it by hand; no coin moves by itself */
    public const REASON_OWNER_MISSING = 'owner_missing';

    public const REASONS = [self::REASON, self::REASON_OWNER_MISSING];

    public const DELIVERED = 'delivered';

    public const STILL_FULL = 'still_full';

    /** the row is not (or no longer) a held order: delivered by someone else a moment ago, paid, or never held for the ceiling */
    public const NOT_HELD = 'not_held';

    public const FAILED = 'failed';

    /** the words of the trail (f_payment_gateways__held_order_log.result) */
    public const LOG_OK = 'ok';

    public const LOG_ALREADY_RELEASED = 'already_released';

    public const LOG_FAILED = 'failed';

    public const LOG_TABLE = 'f_payment_gateways__held_order_log';

    /** the notice the buyer gets when the held order is delivered (declared in feature.json slots.notification_types) */
    public const NOTICE = 'payment_gateways.held_order_delivered';

    public static function heldQuery()
    {
        return CoinLog::query()->where('status', 0)->whereIn('pending_reason', self::REASONS);
    }

    /** @return self::DELIVERED|self::STILL_FULL|self::NOT_HELD|self::FAILED */
    public function deliver(int $coinLogId, ?int $adminId = null): string
    {
        $caller = new class {
            use PaymentTrait;
        };
        $sent = null;
        $okRowId = null;

        try {
            $result = DB::transaction(function () use ($coinLogId, $adminId, $caller, &$sent, &$okRowId) {
                // the row is locked and judged again under the lock: two presses at once meet here, the second one finds it delivered
                $row = CoinLog::query()->whereKey($coinLogId)->lockForUpdate()->first();
                if (! $row || (int) $row->status !== 0 || ! in_array($row->pending_reason, self::REASONS, true)) {
                    return $this->trail($coinLogId, $adminId, 0, self::LOG_ALREADY_RELEASED, $row ? 'not_held' : 'no_order', self::NOT_HELD);
                }

                $coins = (int) $row->obtained_coins;

                // PayPal's callback finds its order by the gateway reference (trx), every other gateway by the row's id: the key each one is looked up by
                $answer = $caller->webhookPayment($row->method === 'paypal' ? $row->trx : $row->getKey(), $row->method)->getData(true);
                if (($answer['status'] ?? null) === true) {
                    if ($row->user_type === User::class) {
                        $sent = [(int) $row->user_id, $coins];
                    }

                    $answer = $this->trail($coinLogId, $adminId, $coins, self::LOG_OK, null, self::DELIVERED);
                    $okRowId = $this->lastRowId;

                    return $answer;
                }

                $fresh = CoinLog::query()->whereKey($row->getKey())->first();
                if ($fresh && (int) $fresh->status === 0 && $fresh->pending_reason === self::REASON_OWNER_MISSING) {
                    return $this->trail($coinLogId, $adminId, $coins, self::LOG_FAILED, self::REASON_OWNER_MISSING, self::FAILED);
                }
                if ($fresh && (int) $fresh->status === 0 && $fresh->pending_reason === self::REASON) {
                    return $this->trail($coinLogId, $adminId, $coins, self::LOG_FAILED, 'buyer_at_ceiling', self::STILL_FULL);
                }

                return $this->trail($coinLogId, $adminId, $coins, self::LOG_FAILED, 'not_delivered', self::FAILED);
            });
        } catch (Throwable $e) {
            report($e);
            // DB::transaction can throw AFTER its commit (a callback or listener of the commit that is not guarded). Whether the credit stands is
            // read from outside the transaction: this press's own ok row and a paid order mean it does, and then it is a delivery, not a failure.
            if ($okRowId === null || ! $this->committed($coinLogId, $okRowId)) {
                $this->trailAfterRollback($coinLogId, $adminId, $e);

                return self::FAILED;
            }
            $result = self::DELIVERED;
        }

        Log::info('Held order delivery pressed', ['coin_log_id' => $coinLogId, 'admin_id' => $adminId, 'result' => $result]);

        if ($sent !== null) {
            [$userId, $coins] = $sent;
            AfterCommit::guarded(
                fn () => Notifier::sendSafely(self::NOTICE, $userId, ['coins' => number_format($coins)]),
                'held order delivery: the notice to the buyer failed',
                ['coin_log_id' => $coinLogId, 'user_id' => $userId],
            );
        }

        return $result;
    }

    private ?int $lastRowId = null;

    private function committed(int $coinLogId, int $okRowId): bool
    {
        return DB::table(self::LOG_TABLE)->where('id', $okRowId)->where('result', self::LOG_OK)->exists()
            && (int) DB::table('coin_logs')->where('id', $coinLogId)->value('status') === 1;
    }

    protected function trail(int $coinLogId, ?int $adminId, int $coins, string $logResult, ?string $reason, string $answer): string
    {
        $this->lastRowId = (int) DB::table(self::LOG_TABLE)->insertGetId([
            'coin_log_id' => $coinLogId, 'admin_id' => $adminId, 'coins' => $coins, 'result' => $logResult, 'reason' => $reason, 'created_at' => now(),
        ]);

        return $answer;
    }

    private function trailAfterRollback(int $coinLogId, ?int $adminId, Throwable $e): void
    {
        try {
            DB::table(self::LOG_TABLE)->insert([
                'coin_log_id' => $coinLogId, 'admin_id' => $adminId, 'coins' => 0, 'result' => self::LOG_FAILED, 'reason' => 'exception', 'created_at' => now(),
            ]);
        } catch (Throwable) {
            Log::error('Held order delivery: the failed press could not be written to its trail', ['coin_log_id' => $coinLogId, 'admin_id' => $adminId, 'error' => $e->getMessage()]);
        }
    }
}
