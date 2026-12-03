<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Every ->afterCommit() dispatch and every DB::afterCommit(...) closure land
 * in the exact same list — DatabaseTransactionsManager::addCallback(), run
 * back by DatabaseTransactionRecord::executeCallbacks() with a bare foreach
 * and NO try/catch (vendor/laravel/framework/src/Illuminate/Database/
 * DatabaseTransactionRecord.php:66-71). The transaction has already committed by
 * the time this list runs, so one callback throwing (a Redis blip on a queue
 * push, most commonly) silently skips every callback registered after it —
 * the caller's own guarded callbacks included — and the exception then
 * escapes DB::transaction() itself and reaches the user as a 500, after
 * the data has already been written.
 *
 * This is the ONE place that registers a post-commit callback and swallows
 * what it throws, logging the Throwable object (not its message, so class/
 * file/line survive) instead. Use it for anything registered after a commit
 * that must never be allowed to starve what comes after it — never register
 * ->afterCommit() or DB::afterCommit() directly for that kind of callback.
 *
 * report() below hands the
 * Throwable to whatever the app's exception handler does with it -
 * Log::error via app/Exceptions/Handler.php's reportable() callback, same as
 * everything else here. Measured: no tracker (Sentry/Bugsnag/Flare/Rollbar)
 * is installed in composer.json, vendor/, or config/ - so this is a second
 * log line, not a page or an alert. Do not add one without also standing up
 * a tracker to receive it.
 */
final class AfterCommit
{
    public static function guarded(\Closure $callback, string $logMessage, array $logContext = []): void
    {
        DB::afterCommit(function () use ($callback, $logMessage, $logContext) {
            try {
                $callback();
            } catch (Throwable $e) {
                // This used to be
                // a single Log::error() call, indistinguishable in the logs
                // from a routine network/queue blip (the case this class
                // exists for). A programming bug here — Error/TypeError, not
                // a transient failure — was going unnoticed the same way:
                // measured case was a nullable foreign-key column reaching a
                // job's non-nullable int constructor param, silently losing
                // a record write with no retry and no
                // failed_jobs row.
                //
                // Still never re-thrown: this runs on
                // DatabaseTransactionRecord::executeCallbacks()'s bare
                // foreach with no try/catch, so re-throwing here would
                // starve every callback registered after this one — the
                // exact failure mode this class exists to prevent (see
                // the guard above). report() is the one addition: it hands
                // Error/TypeError to the app's exception handler so it is
                // logged distinctly from a routine queue blip (see the
                // class-level note — there is no tracker installed
                // to page/alert on it today).
                //
                // report() itself
                // throws — Handler::reportThrowable() re-throws the original
                // exception when newLogger() fails (a dead logger, the exact
                // case this class exists for), and its reportCallbacks loop
                // (app/Exceptions/Handler.php's Log::error callback among
                // them) runs with no try/catch of its own. Left bare, that
                // re-thrown/failing report() escaped this catch block and
                // starved every callback registered after this one, after
                // the transaction already committed — the same failure mode
                // the guard above prevents, reintroduced by this class's own reporting step.
                if (!($e instanceof \Exception)) {
                    try {
                        report($e);
                    } catch (Throwable $reportingFailure) {
                        // Nothing left to do here but drop it and fall
                        // through to the Log::error below.
                    }
                }

                try {
                    Log::error($logMessage, $logContext + ['exception' => $e]);
                } catch (Throwable $loggingFailure) {
                    // A logger that itself throws (disk full,
                    // syslog socket gone) must not escape this callback —
                    // that would starve every callback registered after it,
                    // after the transaction already committed, over a logging
                    // failure. Nothing left to do here but drop it.
                }
            }
        });
    }
}
