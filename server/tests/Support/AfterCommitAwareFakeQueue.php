<?php

namespace Tests\Support;

use Illuminate\Contracts\Queue\Queue as QueueContract;
use Illuminate\Queue\Queue as BaseQueue;
use PHPUnit\Framework\Assert;

/**
 * Illuminate\Support\Testing\Fakes\
 * QueueFake::push() records the job directly and NEVER calls
 * Illuminate\Queue\Queue::enqueueUsing() — the one place ->afterCommit() /
 * ShouldQueueAfterCommit is actually honoured (it is what registers the push
 * on Illuminate\Database\DatabaseTransactionsManager instead of firing it
 * immediately). Every real queue driver that supports deferred dispatch
 * (RedisQueue, DatabaseQueue, ...) routes push() through enqueueUsing();
 * QueueFake does not. A test built on QueueFake therefore cannot tell "this
 * push was deferred to after the commit" apart from "this push fired
 * immediately, mid-transaction" — measured: a ->afterCommit() dispatch made
 * from inside an open transaction was recorded by QueueFake before the
 * transaction ever committed.
 *
 * This fake goes through the real push() -> enqueueUsing() plumbing (via
 * extending the actual Illuminate\Queue\Queue base class every real driver
 * extends), so ->afterCommit() is honoured exactly as it is in production,
 * while still only recording jobs — nothing is ever actually executed.
 */
class AfterCommitAwareFakeQueue extends BaseQueue implements QueueContract
{
    /** @var array<int, object|string> */
    private array $pushed = [];

    /** @var \Closure(object|string): void */
    private \Closure $onPush;

    /** @var \Closure(object|string): void */
    private \Closure $afterPush;

    /**
     * @param \Closure|null $onPush   fires BEFORE the job is recorded into
     *        $pushed - a throw here simulates the push itself never reaching
     *        the queue (a sibling case,
     *        already covered by a feature's dispatch-fallback test).
     * @param \Closure|null $afterPush fires AFTER the job is recorded into
     *        $pushed - a throw here simulates a push that DID reach the
     *        queue (a worker could pick it up and run it for real) but whose
     *        acknowledgement was lost on the way back to the caller
     *        (the other case: dispatch()
     *        succeeds, the ack is what fails).
     */
    public function __construct($container, ?\Closure $onPush = null, ?\Closure $afterPush = null)
    {
        $this->container = $container;
        $this->onPush = $onPush ?? function () {};
        $this->afterPush = $afterPush ?? function () {};

        // Every real queue
        // connection in config/queue.php sets 'after_commit' => true, which
        // Illuminate\Queue\Connectors\*Connector reads into this exact
        // property on construction. Without it, shouldDispatchAfterCommit()
        // falls through to false for a plain dispatch()->onQueue() call (no
        // explicit ->afterCommit() chain), so it fired immediately here
        // instead of registering on db.transactions — meaning a raw
        // dispatch made from inside an open transaction was recorded as
        // "succeeded" before the transaction ever committed, and could never
        // exhibit the ordering bug in a test at all.
        $this->dispatchAfterCommit = true;
    }

    public function size($queue = null)
    {
        return count($this->pushed);
    }

    public function pendingSize($queue = null)
    {
        return count($this->pushed);
    }

    public function delayedSize($queue = null)
    {
        return 0;
    }

    public function reservedSize($queue = null)
    {
        return 0;
    }

    public function creationTimeOfOldestPendingJob($queue = null)
    {
        return null;
    }

    /**
     * Resolving Illuminate\Contracts\Queue\Factory::class is aliased to the
     * 'queue' container key (Application::registerCoreContainerAliases()),
     * and Bus\Dispatcher resolves the queue to push onto via
     * app(Factory::class)->connection($name) — so this instance, bound
     * directly under 'queue' in a test, must answer connection() itself,
     * exactly like the real QueueManager and QueueFake both do.
     */
    public function connection($name = null)
    {
        return $this;
    }

    public function push($job, $data = '', $queue = null)
    {
        return $this->enqueueUsing(
            $job,
            $this->createPayload($job, $queue, $data),
            $queue,
            null,
            function ($payload, $queue) use ($job) {
                ($this->onPush)($job);
                $this->pushed[] = $job;
                ($this->afterPush)($job);

                return 'aca-fake-job-' . count($this->pushed);
            }
        );
    }

    public function pushRaw($payload, $queue = null, array $options = [])
    {
        return null;
    }

    public function later($delay, $job, $data = '', $queue = null)
    {
        return $this->push($job, $data, $queue);
    }

    public function pop($queue = null)
    {
        return null;
    }

    /**
     * @return array<int, object|string>
     */
    public function pushed(string $jobClass): array
    {
        return array_values(array_filter(
            $this->pushed,
            fn ($job) => $job instanceof $jobClass
        ));
    }

    public function assertPushed(string $jobClass): void
    {
        Assert::assertNotEmpty(
            $this->pushed($jobClass),
            "Expected job [{$jobClass}] to be pushed, but it was not."
        );
    }
}
