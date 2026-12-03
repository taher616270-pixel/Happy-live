<?php
namespace Modules\Wallet\Helpers;

use Modules\Wallet\Enum\CoinLogType;
use Modules\Wallet\Entities\UserCoinLog;
use Carbon\Carbon;
use Illuminate\Support\Str;

class UserCoinLogHelper
{
    public static function logByType(
        int $userId,
        float $amount,
        float $amountBefore,
        CoinLogType $type,
        ?string $itemNameOverride = null,
        float $helperAmount = 0,
        ?string $fromDate = null,
        ?string $toDate = null,
        ?string $userType = null,
        ?string $idempotencyKey = null
    ): ?int {
        $meta = $type->meta();

        if ($idempotencyKey !== null && $meta['queue_job']) {
            // these lines are merged into the previous row by a queued job: a per-row key cannot hold on them
            throw new \InvalidArgumentException("{$type->typeValue()} is a merged ledger type and cannot carry an idempotency key");
        }

        $logData = [
            'user_id'       => $userId,
            'type'          => $type->typeValue(),
            'sub_type'      => $meta['sub_type'],
            'amount'        => $amount,
            'amount_before' => $amountBefore,
            'item_name'     => $itemNameOverride ?? $meta['item_name'],
            'helper_amount' => $helperAmount,
            'from_date'     => $fromDate ?? now(),
            'to_date'       => $toDate ?? now(),
            'user_type'     => $userType,
            'idempotency_key' => $idempotencyKey,
        ];

        if ($meta['queue_job']) {
            $jobClass = $meta['queue_job'];

            // Guarded (adversarial review, 2026-09-24, HIGH-2): called from
            // ~30 sites, several of them (GiftPayment::charge among them)
            // inside a caller's money transaction. A raw dispatch here rides
            // the same unprotected DatabaseTransactionsManager callback list
            // every other afterCommit callback does — one queue-push failure
            // would starve every callback registered after it in that
            // transaction. AfterCommit::guarded() degrades to an immediate
            // call when there is no open transaction, so this is a no-op
            // change for every caller outside one.
            // one key per call, threaded into both the queued job and
            // the synchronous fallback below so whichever actually writes
            // first claims it in coin_log_dispatch_claims and the other is a
            // safe no-op instead of a duplicate/double-merged row.
            $dispatchKey = (string) Str::uuid();

            \App\Support\AfterCommit::guarded(function () use ($jobClass, $userId, $amountBefore, $amount, $helperAmount, $type, $meta, $itemNameOverride, $fromDate, $dispatchKey) {
                $job = new $jobClass(
                    $userId,
                    $amountBefore,
                    $amount,
                    $helperAmount,
                    $type->typeValue(),
                    $meta['sub_type'],
                    $itemNameOverride ?? $meta['item_name'],
                    $fromDate ?? now(),
                    $dispatchKey
                );

                try {
                    dispatch($job)->onQueue('log_user_coin');
                } catch (\Throwable $e) {
                    // a dispatch failure (Redis blip) must not lose the ledger entry: the job's own handle() runs
                    // synchronously and writes the exact row the job would have (LogUserCumulativeCoinProfit's
                    // merge-into-last-log included), then the exception is re-thrown so the Log::error below still fires.
                    $job->handle();

                    throw $e;
                }
            }, 'user coin log job dispatch failed after a committed transaction', ['user_id' => $userId, 'job' => $jobClass]);

            return null;
        }

        // the id of the line is what CoinsRecharged carries, so it comes from this insert and not from the key
        return (int) UserCoinLog::create($logData)->getKey();
    }
}
