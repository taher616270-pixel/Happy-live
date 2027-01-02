<?php

namespace Modules\Invitation\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Modules\Invitation\Services\InvitationCommission;
use Throwable;

/**
 * The inviter's commission on a charge that has ALREADY committed
 * (meow-live-backend#144).
 *
 * It used to run inline after the charge, inside the controller's try/catch: a
 * deadlock or a throw in the commission answered "failed" for a
 * transfer that had gone through, and the user sent it again.
 *
 * Safe to run any number of times: InvitationCommission::book books one
 * commission per charge, guarded by UNIQUE(charge_id, source_type) on
 * user_earn_invitations, and a throw rolls its whole transaction back.
 */
class ApplyChargeInvitationCommissionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const QUEUE = 'wallet';

    public $timeout = 120;

    /**
     * Where the coins came from (RechargeCommission::SOURCE_*). A plain property with a default, not a promoted one: a job queued BEFORE this
     * field existed is revived without it and must read '' (a source that earns nothing), not fail on an uninitialized property.
     */
    public string $source = '';

    public $backoff = [60, 120, 300, 600, 1800, 3600];

    public function __construct(
        public int $receiverId,
        public int|float|string $amount,
        public int $chargeId,
        string $source = '',
    ) {
        $this->source = $source;
    }

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addDay();
    }

    public function handle(): void
    {
        app(InvitationCommission::class)->book($this->receiverId, $this->amount, $this->chargeId, $this->source);
    }

    /**
     * Never throws: the charge is committed and the caller must answer success.
     * Queue unreachable -> run inline; inline fails too -> failed_jobs, where
     * queue:retry replays it like any worker failure.
     */
    public static function dispatchForCharge(int $receiverId, int|float|string $amount, int $chargeId, string $source = ''): void
    {
        $job = (new self($receiverId, $amount, $chargeId, $source))->onQueue(self::QUEUE);

        try {
            app(\Illuminate\Contracts\Bus\Dispatcher::class)->dispatch($job);

            return;
        } catch (Throwable $e) {
            Log::error('ApplyChargeInvitationCommissionJob dispatch failed - running inline', [
                'charge_id' => $chargeId, 'error' => $e->getMessage(),
            ]);
        }

        try {
            $job->handle();
        } catch (Throwable $inner) {
            self::recordForReplay($job, $inner);
        }
    }

    private static function recordForReplay(self $job, Throwable $cause): void
    {
        $connectionName = (string) config('queue.default');

        try {
            $queueName = self::QUEUE;
            $queue = app('queue')->connection($connectionName);
            $raw = (fn () => $this->createPayload($job, $queueName))->call($queue);

            app('queue.failer')->log($connectionName, self::QUEUE, $raw, $cause);

            Log::critical('MONEY-CRITICAL: charge invitation commission could not run - recorded in failed_jobs, replay with queue:retry', [
                'charge_id' => $job->chargeId, 'receiver_id' => $job->receiverId, 'amount' => $job->amount, 'error' => $cause->getMessage(),
            ]);
        } catch (Throwable $recordError) {
            Log::critical('MONEY-CRITICAL: charge invitation commission LOST - not even failed_jobs could record it', [
                'charge_id' => $job->chargeId, 'receiver_id' => $job->receiverId, 'amount' => $job->amount,
                'error' => $cause->getMessage(), 'record_error' => $recordError->getMessage(),
            ]);
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::critical('MONEY-CRITICAL: charge invitation commission job failed for good - replay it with queue:retry (idempotent per charge_id); never credit by hand', [
            'charge_id' => $this->chargeId,
            'receiver_id' => $this->receiverId,
            'amount' => $this->amount,
            'error' => $exception->getMessage(),
        ]);
    }
}
