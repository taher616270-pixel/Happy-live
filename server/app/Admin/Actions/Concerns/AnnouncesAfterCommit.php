<?php

namespace App\Admin\Actions\Concerns;

use Closure;
use Illuminate\Notifications\Notification;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Queue\CallQueuedClosure;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification as NotificationRouter;
use Throwable;

/**
 * Tell someone about something the panel has already done.
 *
 * Every announcement these actions make ends in
 * Common::send_firebase_notification(), which POSTs to fcm.googleapis.com
 * through the Http client (Common.php:1316). That client throws
 * ConnectionException on a DNS failure, a refused connection or a timeout, and
 * the actions used to make the call in one of two places that both let it decide
 * the outcome of what it was announcing:
 *
 *   - INSIDE DB::transaction(), where the throw rolled the whole thing back:
 *     one bad second on the wire undid an entity charge that had been granted
 *     (a feature's charge action), rows and side effects together.
 *   - AFTER the commit but INSIDE the try{} whose catch answers the operator,
 *     where the throw reported a grant that had landed as a failure
 *     (DedicateAction and the feature dedicate actions,
 *     BanUser, BanUserId). Nothing on those screens is idempotent, so the
 *     operator's next move -- pressing dedicate again -- is the damage: double
 *     the days that were authorised.
 *
 * So the announcement goes on a queue and its failures are logged, never
 * returned. 'notification' is the queue the shipped worker consumes
 * (docker/jobs-supervisor.conf:28); dispatching anywhere else would accept the
 * job into Redis and leave it there forever, which is how the plural
 * 'notifications' lost a whole backfill's worth of messages once already
 * (a feature's notification-queue test).
 *
 * Two rules for the closures handed to announceAfterCommit(), both enforced by
 * tests/Feature/Regression/AdminActionAnnouncementsAreAfterCommitTest:
 *
 *   1. Capture ids and scalars, never a Request and never an Eloquent model.
 *      CallQueuedClosure serializes the closure whole, including everything it
 *      closes over; a Request carries a route resolver Closure and cannot be
 *      serialized at all, and a model would be frozen at the state it had before
 *      the write. Re-read inside the closure instead: by the time the worker
 *      runs, the committed row is the truth.
 *   2. The call belongs after the writes are committed. A queued announcement
 *      dispatched inside a transaction can be picked up by a worker before that
 *      transaction commits.
 */
trait AnnouncesAfterCommit
{
    /** The queue docker/jobs-supervisor.conf's critical-worker consumes. */
    private const ANNOUNCEMENT_QUEUE = 'notification';

    /**
     * Announce it on the queue. Use this whenever the announcement reaches
     * Firebase itself, which is all of them except the ones noted below.
     *
     * @param string               $what    what is being announced, for the log line
     * @param array<string, mixed> $context ids that identify the thing, for the log line
     */
    protected function announceAfterCommit(string $what, array $context, Closure $announcement): void
    {
        try {
            Bus::dispatch(
                CallQueuedClosure::create($announcement)->onQueue(self::ANNOUNCEMENT_QUEUE)
            );
        } catch (Throwable $e) {
            $this->announcementFailed($what, $context, $e);
        }
    }

    /**
     * Announce it here, but never let it decide the outcome.
     *
     * For CustomNotification::sendTranslated() only, and for a measured reason:
     * sendTranslated() defers its own Firebase call with dispatch(...)->afterResponse()
     * (CustomNotification.php:1002), and an after-response callback is run by
     * Application::terminate(), which the HTTP kernel calls per request and the
     * queue worker calls only when the worker process itself exits. Putting
     * sendTranslated() on the queue would therefore hold its push until the worker
     * shuts down -- up to --max-jobs=1000 jobs later. It is already off the
     * response path where it stands; what it was missing is this catch.
     *
     * @param string               $what    what is being announced, for the log line
     * @param array<string, mixed> $context ids that identify the thing, for the log line
     */
    protected function announceInline(string $what, array $context, Closure $announcement): void
    {
        try {
            $announcement();
        } catch (Throwable $e) {
            $this->announcementFailed($what, $context, $e);
        }
    }

    /**
     * Mail it, on the same queue, with the same promise.
     *
     * The entity decision notifications import ShouldQueue without implementing
     * it, so ->notify() hands them straight to the mail channel and a dead SMTP
     * host used to answer the admin {"status":false} for a decision that had
     * already been written. SendQueuedNotifications is exactly the job Laravel
     * dispatches for a notification that IS queued, so this changes nothing
     * about what the applicant receives and keeps working unchanged if those
     * notifications later become ShouldQueue themselves.
     *
     * @param array<string, mixed> $context ids that identify the thing, for the log line
     */
    protected function mailAfterCommit(string $what, array $context, ?string $address, Notification $mail): void
    {
        if (!$address) {
            return;
        }

        try {
            Bus::dispatch(
                (new SendQueuedNotifications(NotificationRouter::route('mail', $address), $mail, ['mail']))
                    ->onQueue(self::ANNOUNCEMENT_QUEUE)
            );
        } catch (Throwable $e) {
            $this->announcementFailed($what . ' mail', $context + ['notification' => $mail::class], $e);
        }
    }

    /**
     * Throwable, not Exception, for the reason this trait exists: nothing on the
     * announcement path gets to decide the outcome of the thing it is
     * announcing.
     *
     * @param array<string, mixed> $context
     */
    private function announcementFailed(string $what, array $context, Throwable $e): void
    {
        Log::error($what . ' could not be announced', $context + \App\Support\FailureForLog::of($e));
    }
}
