<?php

namespace App\Jobs;

use App\Support\Outbox\Outbox;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Runs one effect-outbox row (App\Support\Outbox\Outbox::run). One attempt: the outbox keeps its own attempts and backoff, and the sweeper dispatches the
 * row again when this job, the queue or the worker is lost, so a job-level retry would only race the lease.
 */
class RunOutboxJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $tries = 1;

    public $timeout = 120;

    public function __construct(public int $outboxId)
    {
    }

    public function handle(): void
    {
        Outbox::run($this->outboxId);
    }
}
