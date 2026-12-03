<?php

declare(strict_types=1);

namespace App\Support\Outbox;

/**
 * The steps of the effect outbox: a feature registers the work it owes after a request answered, under a kind ("gift_send") and a step name, from its
 * provider (like FeatureCalls). A step the outbox row names but nobody registered (the feature is closed or not installed) is skipped: the row does not wait
 * for it, and does not run it later if the feature opens.
 *
 * The handler takes the row's payload and its batch key and does the step's whole effect with plain database writes: it runs INSIDE the transaction that
 * also writes the step's "done" row, so a handler that throws leaves nothing behind and a handler that returns is never run again for that row. That makes
 * a handler free to be non-idempotent on its own tables, but NOT free to do what a transaction cannot undo (a queue push, a call to another server): those
 * belong in an `atMostOnce` step, or after the commit with their own key.
 *
 * Options:
 *   neverGiveUp  the step is retried for as long as it fails (with the backoff cap) and says so loudly; for what somebody is owed (the receiver's diamonds).
 *   atLeastOnce  the step runs OUTSIDE any transaction and its done row is written after it: for a queue push on an after_commit connection, which a
 *                transaction would hold back until after the done row (a push that then fails would be lost). Repeatable handlers only: a failure runs it again.
 *   atMostOnce   the step is claimed FIRST (own commit) and then run outside any transaction: a Redis counter, a publish. It is not run again if it died.
 */
final class OutboxSteps
{
    /** @var array<string, array<string, array{handler: \Closure, neverGiveUp: bool, atMostOnce: bool, atLeastOnce: bool}>> */
    private static array $steps = [];

    /** @var array<string, array{connection: ?string, ordered: bool, lease: int}> */
    private static array $kinds = [];

    /**
     * How a kind is run. connection: the queue connection its worker listens on (null = the default). ordered: the rows of one subject run in the order they
     * were written (a row waits while an older row of the same subject is pending-and-fresh or running with a live lease). lease: seconds a worker holds
     * a row; keep it short for an ordered kind, because a dead worker's row blocks the newer rows of its subject until the lease runs out.
     */
    public static function configure(string $kind, ?string $connection = null, bool $ordered = false, int $lease = Outbox::LEASE_SECONDS): void
    {
        self::$kinds[$kind] = ['connection' => $connection, 'ordered' => $ordered, 'lease' => max(1, $lease)];
    }

    /** @return array{connection: ?string, ordered: bool, lease: int} */
    public static function kind(string $kind): array
    {
        return self::$kinds[$kind] ?? ['connection' => null, 'ordered' => false, 'lease' => Outbox::LEASE_SECONDS];
    }

    public static function register(string $kind, string $step, \Closure $handler, bool $neverGiveUp = false, bool $atMostOnce = false, bool $atLeastOnce = false): void
    {
        self::$steps[$kind][$step] = ['handler' => $handler, 'neverGiveUp' => $neverGiveUp, 'atMostOnce' => $atMostOnce, 'atLeastOnce' => $atLeastOnce];
    }

    /** @return array{handler: \Closure, neverGiveUp: bool, atMostOnce: bool, atLeastOnce: bool}|null */
    public static function get(string $kind, string $step): ?array
    {
        return self::$steps[$kind][$step] ?? null;
    }

    /** for tests: forget every registered step of a kind (or all) */
    public static function forget(?string $kind = null): void
    {
        if ($kind === null) {
            self::$steps = [];
            self::$kinds = [];

            return;
        }
        unset(self::$steps[$kind], self::$kinds[$kind]);
    }
}
