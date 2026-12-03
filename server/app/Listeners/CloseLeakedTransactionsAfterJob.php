<?php

namespace App\Listeners;

use App\Services\TransactionLeakGuard;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;

/**
 * Same leak, different long-lived process:
 * a `queue:work` worker also reuses its database connections across many
 * jobs in one PHP process (no Octane required), so a job whose early
 * `return`/uncaught path skips a matching commit()/rollBack() leaves the
 * NEXT job on this worker starting one transaction level deep.
 *
 * Registered on both JobProcessed (the success path) and
 * JobExceptionOccurred (fired for every exception during a job's handle(),
 * before Laravel decides to retry or mark it failed) so a leak is caught
 * regardless of how the job ended - JobFailed alone would miss a job that
 * gets retried and leaks again on every attempt.
 *
 * handleProcessing() (JobProcessing, fired right before the job runs) is not
 * optional: the test suite's queue connection is `sync`, so a job dispatched
 * inline during a DatabaseTransactions/RefreshDatabase test fires these same
 * events at transaction level 1 (the test's own wrapping transaction) before
 * the job even starts. Without a captured baseline, handleProcessed() would
 * read that 1 as a leak and roll back the test's transaction mid-test. See
 * TransactionLeakGuard's "BASELINE, NOT ZERO" docblock.
 */
class CloseLeakedTransactionsAfterJob
{
    public function handleProcessing(JobProcessing $event): void
    {
        TransactionLeakGuard::captureBaseline();
    }

    public function handleProcessed(JobProcessed $event): void
    {
        TransactionLeakGuard::closeAnyOpenTransactions(
            'queue job ' . $event->job->resolveName() . ' (processed, connection ' . $event->connectionName . ')'
        );
    }

    public function handleExceptionOccurred(JobExceptionOccurred $event): void
    {
        TransactionLeakGuard::closeAnyOpenTransactions(
            'queue job ' . $event->job->resolveName() . ' (exception, connection ' . $event->connectionName . ')'
        );
    }
}
