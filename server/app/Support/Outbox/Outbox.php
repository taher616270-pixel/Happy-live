<?php

declare(strict_types=1);

namespace App\Support\Outbox;

use App\Jobs\RunOutboxJob;
use App\Support\AfterCommit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * The effect outbox: what a request owes AFTER it answered is written as one row in the request's own transaction (enqueue), run by a queue worker step by
 * step (run), and picked up again by the sweeper when the worker, the queue or the dispatch itself was lost (sweep). Nothing is lost because the row is
 * committed or rolled back WITH the money it belongs to; nothing runs twice because every step writes its own "done" row in the same transaction as its effect.
 *
 * Statuses of a row: pending (waiting, maybe for its next attempt), running (a worker holds the lease), done, failed (gave up after MAX_ATTEMPTS: only
 * `outbox:sweep --retry=<id>` runs it again). A step registered `neverGiveUp` keeps its row pending for as long as it fails. The steps are registered by
 * the features that own them (OutboxSteps); see there for what a handler may do.
 */
final class Outbox
{
    public const MAX_ATTEMPTS = 8;

    public const LEASE_SECONDS = 60;

    /** a row is left to its own dispatch this long before the sweeper dispatches it again */
    public const SWEEP_AFTER_SECONDS = 30;

    public const KEEP_DONE_DAYS = 7;

    private const BACKOFF_CAP_SECONDS = 300;

    /** an older pending row of the same subject holds a newer ordered row back for at most this long after it was written */
    public const PENDING_BLOCKS_SECONDS = 60;

    /** a waiting row tells the older pending row it waits for to a worker once that one is this old (its own dispatch should have run it by now) */
    public const NUDGE_AFTER_SECONDS = 2;

    /** a waiting row looks again this soon while the row it waits for is pending */
    public const PENDING_LOOK_SECONDS = 3;

    /**
     * Writes the row. Call it INSIDE the transaction of what it belongs to: it is committed or rolled back with it, and the worker is told only after the
     * commit. A row of the same (kind, batch key) already there makes this a no-op (false): the batch key is what makes a retried request owe once.
     *
     * @param  array<string, mixed>  $payload  everything the steps need (plain values: it is JSON)
     * @param  list<string>  $steps  the steps this row runs, in order
     */
    public static function enqueue(string $kind, string $batchKey, array $payload, array $steps, ?int $subjectId = null, string $queue = 'default'): bool
    {
        $inserted = DB::table('effect_outbox')->insertOrIgnore([
            'kind' => $kind,
            'batch_key' => $batchKey,
            'subject_id' => $subjectId,
            'queue' => $queue,
            'steps' => json_encode(array_values($steps), JSON_THROW_ON_ERROR),
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'status' => 'pending',
            'attempts' => 0,
            'created_at' => now(),
        ]);

        if ($inserted !== 1) {
            return false;
        }

        $id = (int) DB::getPdo()->lastInsertId();
        AfterCommit::guarded(
            fn () => self::dispatch($id, $kind, $queue),
            'the outbox dispatch failed after a commit: the sweeper picks the row up',
            ['outbox_id' => $id, 'kind' => $kind]
        );

        return true;
    }

    /** @return string done|pending|failed (what the row is now) or skipped (somebody else holds it, or it is not due) */
    public static function run(int $id): string
    {
        $now = now();
        $kindOf = DB::table('effect_outbox')->where('id', $id)->first(['kind']);
        $cfg = OutboxSteps::kind((string) ($kindOf->kind ?? ''));
        $lease = $cfg['lease'];
        $claimed = DB::table('effect_outbox')->where('id', $id)
            ->where(fn ($q) => self::due($q, $now))
            ->update([
                'status' => 'running',
                'lease_until' => $now->copy()->addSeconds($lease),
                'attempts' => DB::raw('attempts + 1'),
            ]);

        if ($claimed !== 1) {
            return 'skipped';
        }

        $row = DB::table('effect_outbox')->where('id', $id)->first();

        if ($cfg['ordered'] && ($blocker = self::blockingOlder($row, $lease)) !== null) {
            // not its turn: give the claim back (the attempt too); the older row wakes this one when it settles, the sweeper if it is lost
            DB::table('effect_outbox')->where('id', $id)->where('status', 'running')
                ->update(['status' => 'pending', 'lease_until' => null, 'attempts' => DB::raw('GREATEST(attempts - 1, 0)')]);

            // an older row that is pending, due and was never picked up (its own dispatch was lost) is told to a worker now, not at the next sweep
            $pendingBlocker = $blocker->status === 'pending';
            if ($pendingBlocker && $blocker->next_attempt_at === null && Carbon::parse($blocker->created_at)->lt(now()->subSeconds(self::NUDGE_AFTER_SECONDS))) {
                self::dispatch((int) $blocker->id, (string) $blocker->kind, (string) $blocker->queue);
            }
            // and a second look soon: a few seconds while the older row is pending, once its lease is certainly over when it is running (a dead worker's row
            // holds this one for the lease and no longer)
            self::dispatch($id, (string) $row->kind, (string) $row->queue, $pendingBlocker ? self::PENDING_LOOK_SECONDS : $lease + 1);

            return 'waiting';
        }

        $payload = json_decode((string) $row->payload, true) ?: [];
        $names = json_decode((string) $row->steps, true) ?: [];
        $already = DB::table('effect_outbox_steps')->where('outbox_id', $id)->pluck('status', 'step')->all();

        /** @var array<string, bool> $retry step => neverGiveUp, the steps to run again */
        $retry = [];
        $errors = [];

        foreach ($names as $step) {
            if (isset($already[$step])) {
                continue;
            }
            $def = OutboxSteps::get((string) $row->kind, (string) $step);
            if ($def === null) {
                continue;
            }

            try {
                if ($def['atLeastOnce']) {
                    self::runAtLeastOnce($id, (string) $step, $def['handler'], $payload, (string) $row->batch_key);
                } elseif ($def['atMostOnce']) {
                    self::runAtMostOnce($id, (string) $step, $def['handler'], $payload, (string) $row->batch_key, $errors);
                } else {
                    self::runInTransaction($id, (string) $step, $def['handler'], $payload, (string) $row->batch_key);
                }
            } catch (Throwable $e) {
                $retry[(string) $step] = $def['neverGiveUp'];
                $errors[] = $step . ': ' . Str::limit($e->getMessage(), 200, '');
                Log::warning('outbox step failed', ['outbox_id' => $id, 'kind' => $row->kind, 'step' => $step, 'attempt' => (int) $row->attempts, 'exception' => $e]);
            }

            DB::table('effect_outbox')->where('id', $id)->update(['lease_until' => now()->addSeconds($lease)]);
        }

        $result = self::settle($id, $row, $retry, $errors);
        if ($result === 'pending') {
            // the retry has its own look at the backoff time; the sweeper stays the net under it
            try {
                $next = DB::table('effect_outbox')->where('id', $id)->value('next_attempt_at');
                if ($next !== null) {
                    self::dispatch($id, (string) $row->kind, (string) $row->queue, max(1, Carbon::parse($next)->getTimestamp() - now()->getTimestamp()));
                }
            } catch (Throwable $e) {
                Log::warning('outbox retry look not scheduled: the sweeper has it', ['outbox_id' => $id, 'exception' => $e]);
            }
        }
        if ($cfg['ordered'] && $result !== 'pending') {
            self::wakeNext($row, $cfg);
        }

        return $result;
    }

    /**
     * Dispatches the rows nobody is working on (pending and due, or running with an expired lease, and older than SWEEP_AFTER_SECONDS) and removes the done rows
     * (with their steps) older than KEEP_DONE_DAYS. It only dispatches: the lease taken in run() is what keeps two workers off one row.
     *
     * @return array{dispatched: int, pruned: int}
     */
    public static function sweep(int $limit = 200): array
    {
        $now = now();
        $rows = DB::table('effect_outbox')
            ->where(fn ($q) => self::due($q, $now))
            ->where('created_at', '<', $now->copy()->subSeconds(self::SWEEP_AFTER_SECONDS))
            ->orderBy('id')->limit($limit)->get(['id', 'queue', 'kind']);

        foreach ($rows as $row) {
            self::dispatch((int) $row->id, (string) $row->kind, (string) $row->queue);
        }

        return ['dispatched' => $rows->count(), 'pruned' => self::prune($now->copy()->subDays(self::KEEP_DONE_DAYS))];
    }

    /** a failed row goes back to pending, its next attempt now and its attempts from zero (the done steps stay done) */
    public static function retry(int $id): bool
    {
        return DB::table('effect_outbox')->where('id', $id)->where('status', 'failed')
            ->update(['status' => 'pending', 'attempts' => 0, 'next_attempt_at' => null, 'lease_until' => null]) === 1;
    }

    /** @return array<string, array<string, int>> kind => status => rows (done rows only count the ones still kept) */
    public static function status(): array
    {
        $out = [];
        foreach (DB::table('effect_outbox')->selectRaw('kind, status, COUNT(*) AS n')->groupBy('kind', 'status')->get() as $row) {
            $out[(string) $row->kind][(string) $row->status] = (int) $row->n;
        }

        return $out;
    }

    private static function dispatch(int $id, string $kind, string $queue, int $delaySeconds = 0): void
    {
        $connection = OutboxSteps::kind($kind)['connection'];
        if ($delaySeconds > 0) {
            // a sync queue would run a delayed job at once (and a waiting row would loop): only a real queue can be asked to look again later
            if (config('queue.connections.' . ($connection ?? config('queue.default')) . '.driver') === 'sync') {
                return;
            }
            RunOutboxJob::dispatch($id)->onConnection($connection)->onQueue($queue)->delay($delaySeconds);

            return;
        }
        RunOutboxJob::dispatch($id)->onConnection($connection)->onQueue($queue);
    }

    /**
     * The oldest row of the same kind and subject that is still ahead of this one: pending (a retry waiting out its backoff included: a gift is not
     * published before the one sent before it) but only for PENDING_BLOCKS_SECONDS after it was written, because a gift that reaches the room fast matters
     * more than a strict order while something is broken; or running under a lease that has not run out (a dead worker's row stops blocking the moment its
     * lease ends). A failed or done row never blocks.
     */
    private static function blockingOlder(object $row, int $lease): ?object
    {
        if ($row->subject_id === null) {
            return null;
        }
        $now = now();

        return DB::table('effect_outbox')
            ->where('kind', $row->kind)->where('subject_id', $row->subject_id)->where('id', '<', $row->id)
            ->where(fn ($q) => $q
                ->where(fn ($r) => $r->where('status', 'running')->where('lease_until', '>=', $now))
                ->orWhere(fn ($p) => $p->where('status', 'pending')->where('created_at', '>=', $now->copy()->subSeconds(self::PENDING_BLOCKS_SECONDS))))
            ->orderBy('id')->first(['id', 'kind', 'queue', 'status', 'next_attempt_at', 'created_at']);
    }

    /** the next row of the subject that is waiting its turn is told to a worker now, not at the next sweep */
    private static function wakeNext(object $row, array $cfg): void
    {
        if ($row->subject_id === null) {
            return;
        }
        $next = DB::table('effect_outbox')->where('kind', $row->kind)->where('subject_id', $row->subject_id)->where('id', '>', $row->id)
            ->where('status', 'pending')->whereNull('next_attempt_at')->orderBy('id')->first(['id', 'queue']);
        if ($next !== null) {
            self::dispatch((int) $next->id, (string) $row->kind, (string) $next->queue);
        }
    }

    private static function due($query, Carbon $now): void
    {
        $query->where(fn ($q) => $q->where('status', 'pending')->where(fn ($d) => $d->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', $now)))
            ->orWhere(fn ($q) => $q->where('status', 'running')->where('lease_until', '<', $now));
    }

    /** the effect and the step's "done" row are one commit: a handler that throws leaves nothing, one that returns never runs again */
    private static function runInTransaction(int $id, string $step, \Closure $handler, array $payload, string $batchKey): void
    {
        DB::transaction(function () use ($id, $step, $handler, $payload, $batchKey) {
            // another worker holding the lease past its expiry already did this step: the unique index is what says so
            if (DB::table('effect_outbox_steps')->insertOrIgnore(['outbox_id' => $id, 'step' => $step, 'status' => 'done', 'created_at' => now()]) === 0) {
                return;
            }
            $handler($payload, $batchKey);
        });
    }

    /**
     * Run outside any transaction, the done row written after it. For what a transaction cannot hold (a queue push on an after_commit connection is held back
     * until the commit, which would come after the done row): a failure leaves no done row and the step runs again, so the handler must be repeatable
     * (the room frame carries the same frame_id every time).
     */
    private static function runAtLeastOnce(int $id, string $step, \Closure $handler, array $payload, string $batchKey): void
    {
        if (DB::table('effect_outbox_steps')->where('outbox_id', $id)->where('step', $step)->exists()) {
            return;
        }
        $handler($payload, $batchKey);
        DB::table('effect_outbox_steps')->insertOrIgnore(['outbox_id' => $id, 'step' => $step, 'status' => 'done', 'created_at' => now()]);
    }

    /** claimed first (own commit), then run outside any transaction: what died is not run again, and says so */
    private static function runAtMostOnce(int $id, string $step, \Closure $handler, array $payload, string $batchKey, array &$errors): void
    {
        if (DB::table('effect_outbox_steps')->insertOrIgnore(['outbox_id' => $id, 'step' => $step, 'status' => 'claimed', 'created_at' => now()]) === 0) {
            return;
        }

        try {
            $handler($payload, $batchKey);
            DB::table('effect_outbox_steps')->where('outbox_id', $id)->where('step', $step)->update(['status' => 'done']);
        } catch (Throwable $e) {
            DB::table('effect_outbox_steps')->where('outbox_id', $id)->where('step', $step)->update(['status' => 'failed']);
            $errors[] = $step . ' (not run again): ' . Str::limit($e->getMessage(), 200, '');
            Log::error('outbox at-most-once step failed and will not run again', ['outbox_id' => $id, 'step' => $step, 'exception' => $e]);
        }
    }

    /** @param array<string, bool> $retry */
    private static function settle(int $id, object $row, array $retry, array $errors): string
    {
        $lastError = $errors === [] ? null : Str::limit(implode(' | ', $errors), 1000, '');

        if ($retry === []) {
            DB::table('effect_outbox')->where('id', $id)->update(['status' => 'done', 'done_at' => now(), 'lease_until' => null, 'next_attempt_at' => null, 'last_error' => $lastError]);

            return 'done';
        }

        $attempts = (int) $row->attempts;
        $neverGiveUp = in_array(true, $retry, true);

        if (! $neverGiveUp && $attempts >= self::MAX_ATTEMPTS) {
            DB::table('effect_outbox')->where('id', $id)->update(['status' => 'failed', 'lease_until' => null, 'last_error' => $lastError]);
            Log::error('outbox row gave up', ['outbox_id' => $id, 'kind' => $row->kind, 'attempts' => $attempts, 'steps' => array_keys($retry), 'last_error' => $lastError]);

            return 'failed';
        }

        if ($neverGiveUp && $attempts >= 3) {
            Log::critical('outbox step somebody is owed keeps failing', ['outbox_id' => $id, 'kind' => $row->kind, 'attempts' => $attempts, 'steps' => array_keys($retry), 'last_error' => $lastError]);
        }

        DB::table('effect_outbox')->where('id', $id)->update([
            'status' => 'pending',
            'lease_until' => null,
            'next_attempt_at' => now()->addSeconds(min(self::BACKOFF_CAP_SECONDS, 5 * (2 ** max(0, $attempts - 1)))),
            'last_error' => $lastError,
        ]);

        return 'pending';
    }

    private static function prune(Carbon $before): int
    {
        $pruned = 0;
        for ($round = 0; $round < 20; $round++) {
            $ids = DB::table('effect_outbox')->where('status', 'done')->where('done_at', '<', $before)->orderBy('id')->limit(1000)->pluck('id')->all();
            if ($ids === []) {
                break;
            }
            DB::table('effect_outbox_steps')->whereIn('outbox_id', $ids)->delete();
            $pruned += DB::table('effect_outbox')->whereIn('id', $ids)->delete();
        }

        return $pruned;
    }
}
