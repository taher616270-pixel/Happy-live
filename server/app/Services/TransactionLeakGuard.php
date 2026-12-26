<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

/**
 * Under Octane, one worker process serves many requests over the same
 * long-lived PHP connection objects. A `DB::beginTransaction()` with no
 * matching `commit()`/`rollBack()` on an early-exit path (a `return` before
 * the closing `commit()`, an uncaught exception that skips the `catch`, …)
 * leaves the connection sitting inside an open transaction when the request
 * ends. The NEXT request to land on that same worker then runs every one of
 * its own queries one transaction level deeper than it thinks — Laravel
 * turns that into a SAVEPOINT rather than a real `BEGIN` — and a `rollBack()`
 * anywhere in that second, unrelated request unwinds back to the savepoint
 * and erases work the FIRST request already told its caller succeeded.
 *
 * Point fixes close
 * specific call sites but can never be a complete answer: the attack surface
 * is "every `DB::beginTransaction()` in the codebase", and a new one is one
 * early `return` away from reintroducing the same leak. This is the net
 * underneath those fixes — not a substitute for them: by the time this runs
 * the damage inside the leaked transaction may already include queries that
 * ran at the wrong transaction level, so those point fixes are what
 * prevents the leak in the first place, and this is what stops ONE leaked
 * request from also corrupting every request that lands on the worker
 * after it.
 *
 * Deliberately per-connection, not just the default one: a leak on any
 * resolved connection (e.g. a secondary reporting/read connection some
 * command opens) is exactly as dangerous to whatever shares that connection
 * next.
 *
 * BASELINE, NOT ZERO. closeAnyOpenTransactions() rolls back to whatever
 * level captureBaseline() saw at the start of the SAME request/job, not to
 * zero. In production this is the same thing — a fresh Octane
 * request/queue job starts at level 0, exactly like every manual
 * `$levelBefore = DB::transactionLevel()` guard already scattered through
 * this codebase (DedicateAction and the feature dedicate actions). It stops being the
 * same thing the moment this code runs inside a test: `DatabaseTransactions`/
 * `RefreshDatabase` wrap the ENTIRE test in one outer transaction for the
 * whole test's lifetime (committed back out via rollback in tearDown), and
 * the test suite's queue connection is `sync` — a job dispatched inline
 * during such a test fires the exact same `JobProcessed`/`JobExceptionOccurred`
 * events this class listens for, at transaction level 1 before the job even
 * starts. Rolling that back to zero would silently roll back the test's own
 * wrapping transaction mid-test — not a leak, the guard itself would BE the
 * bug. Capturing the baseline at the start of each request/job and only
 * closing levels ABOVE it leaves any such ambient wrapping transaction
 * completely alone while still catching anything the request/job itself
 * failed to close.
 */
class TransactionLeakGuard
{
    /**
     * A STACK of snapshots, not one slot: sync jobs (dispatchSync, afterResponse)
     * nest, and an inner job's close must not erase the outer job's baseline -
     * otherwise the outer close reads "no baseline" as 0 and rolls back a
     * legitimate ambient transaction.
     *
     * @var list<array<string,int>>
     */
    private static array $baselineStack = [];

    /**
     * Snapshot every resolved connection's current transaction level. Call
     * this at the START of a request/job (Octane's RequestReceived, the
     * queue's JobProcessing) so closeAnyOpenTransactions() at the end knows
     * what "clean" looked like before this turn began.
     */
    public static function captureBaseline(): void
    {
        $snapshot = [];

        if (app()->bound('db')) {
            foreach (app('db')->getConnections() as $name => $connection) {
                $snapshot[$name] = $connection->transactionLevel();
            }
        }

        self::$baselineStack[] = $snapshot;
    }

    /**
     * Roll back every connection still deeper than its captured baseline (0
     * for any connection captureBaseline() never saw — i.e. opened for the
     * first time during this request/job), logging each one as critical.
     * $context is free text identifying what just finished (the request
     * path, the queued job class) so the log line is actionable without a
     * stack trace.
     */
    public static function closeAnyOpenTransactions(string $context): void
    {
        $baselines = array_pop(self::$baselineStack) ?? [];

        if (!app()->bound('db')) {
            return;
        }

        foreach (app('db')->getConnections() as $name => $connection) {
            $baseline = $baselines[$name] ?? 0;
            $level = $connection->transactionLevel();

            if ($level <= $baseline) {
                continue;
            }

            Log::critical(
                "Transaction leak: connection [{$name}] ended {$context} still "
                . ($level - $baseline) . " level(s) deeper than it started. Forcing rollback "
                . "to prevent the next request/job on this worker from running inside it.",
                ['connection' => $name, 'level' => $level, 'baseline' => $baseline, 'context' => $context]
            );

            // One rollBack() call only ever undoes one level (a real ROLLBACK
            // at level 1, a ROLLBACK TO SAVEPOINT at every level above that) -
            // loop until back at baseline. A rollback that itself throws means the
            // counter and the server disagree: a deadlock ends the whole
            // transaction and its savepoints on the server, ROLLBACK TO SAVEPOINT
            // then fails (1305), and Laravel lowers the counter only after a
            // rollback that worked. Left like that, every later job on this worker
            // would start above level 0: no START TRANSACTION, each write committed
            // on its own, a rollback that undoes nothing. So the connection is
            // dropped: the counter is 0 again and the next query opens a new one.
            // disconnect(), not DB::purge(): whoever holds this connection object
            // keeps the one the manager hands out. A turn that started inside
            // somebody else's transaction (baseline above 0) does not drop it: that
            // transaction's own turn, which started at 0, does it when it ends.
            while ($connection->transactionLevel() > $baseline) {
                try {
                    $connection->rollBack();
                } catch (\Throwable $e) {
                    Log::critical(
                        "Transaction leak: rollback itself failed on connection [{$name}] while closing {$context}: {$e->getMessage()}",
                        ['connection' => $name, 'context' => $context]
                    );
                    if ($baseline === 0) {
                        $connection->disconnect();
                    }
                    break;
                }
            }
        }
    }

}
