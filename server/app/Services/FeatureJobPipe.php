<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\RunsEvenWhenFeatureIsOff;
use App\Support\FeatureSwitch;
use Illuminate\Support\Facades\Log;

/**
 * Bus pipe: a job of a feature that is switched off is not run (queued or sync); the module stays installed and its data stays stored.
 *
 * A queued listener, mailable, notification or broadcast travels inside a wrapper of the framework (CallQueuedListener, SendQueuedMailable,
 * SendQueuedNotifications, BroadcastEvent), so the class the bus sees is the base's. The wrapper is opened and the class inside is asked.
 */
final class FeatureJobPipe
{
    /** wrapper class => the property holding what it carries */
    private const WRAPPERS = [
        \Illuminate\Events\CallQueuedListener::class => 'class',
        \Illuminate\Mail\SendQueuedMailable::class => 'mailable',
        \Illuminate\Notifications\SendQueuedNotifications::class => 'notification',
        \Illuminate\Broadcasting\BroadcastEvent::class => 'event',
    ];

    public function handle(object $job, \Closure $next): mixed
    {
        $closed = $this->closedOwner($job);
        if ($closed === null) {
            return $next($job);
        }

        // "closed" may only be the store failing to answer (cache or database down): ask again without the short memory. Unreadable is not off: the job
        // goes back to the queue to be asked again (a worker without a queue job, i.e. sync, cannot wait: it is dropped as below)
        $state = FeatureSwitch::freshState($closed);
        if ($state === true) {
            return $next($job);
        }
        if ($state === null && $this->releaseForLater($job)) {
            return null;
        }

        // dropped and deleted from the queue, as if the code were not there; the line says what went and why (a job queued before the switch closed)
        Log::error('A job of a switched-off feature was dropped without running.', ['job' => method_exists($job, 'displayName') ? $job->displayName() : $job::class, 'feature' => $closed]);

        return null;
    }

    /** how long a job waits when the switch could not be read */
    public const RELEASE_SECONDS = 30;

    private function releaseForLater(object $job): bool
    {
        $queued = $job->job ?? null;
        if (! $queued instanceof \Illuminate\Contracts\Queue\Job) {
            return false;
        }
        Log::error('A job of a feature whose switch could not be read was put back on the queue.', ['job' => $queued->resolveName()]);
        $queued->release(self::RELEASE_SECONDS);

        return true;
    }

    /** the slug of the switched-off feature whose code this job runs (or carries inside a wrapper), or null */
    public function closedOwner(object $job): ?string
    {
        // a queued listener of a user-deletion event runs whatever the switch says (FeatureAwareDispatcher::ALWAYS_RUN: data protection)
        if ($job instanceof \Illuminate\Events\CallQueuedListener) {
            foreach ((array) $job->data as $argument) {
                if (is_object($argument) && in_array($argument::class, FeatureAwareDispatcher::ALWAYS_RUN, true)) {
                    return null;
                }
            }
        }

        for ($depth = 0; $depth < 4; $depth++) {
            if ($job instanceof RunsEvenWhenFeatureIsOff) {
                return null;
            }
            if (FeatureSwitch::classOff($job::class)) {
                return FeatureSwitch::ownerOfClass($job::class);
            }
            if ($job instanceof \Illuminate\Queue\CallQueuedClosure) {
                return $this->closedClosureOwner($job);
            }
            $inner = $this->inner($job);
            if ($inner === null) {
                return null;
            }
            if (is_string($inner)) {
                $inner = ltrim($inner, '\\');
                if (is_a($inner, RunsEvenWhenFeatureIsOff::class, true)) {
                    return null;
                }

                return FeatureSwitch::classOff($inner) ? FeatureSwitch::ownerOfClass($inner) : null;
            }
            $job = $inner;
        }

        return null;
    }

    private function inner(object $job): object|string|null
    {
        foreach (self::WRAPPERS as $wrapper => $property) {
            if ($job instanceof $wrapper) {
                $value = $job->{$property} ?? null;

                return is_object($value) || is_string($value) ? $value : null;
            }
        }

        return null;
    }

    private function closedClosureOwner(\Illuminate\Queue\CallQueuedClosure $job): ?string
    {
        try {
            $closure = $job->closure instanceof \Laravel\SerializableClosure\SerializableClosure ? $job->closure->getClosure() : $job->closure;
            $owner = $closure instanceof \Closure ? FeatureSwitch::ownerOfFile((string) (new \ReflectionFunction($closure))->getFileName()) : null;
        } catch (\Throwable) {
            return null;
        }

        return $owner !== null && ! FeatureSwitch::isOn($owner) ? $owner : null;
    }
}
