# The effect outbox

What a request owes **after it answered** (levels, diamonds, the room's boom, the frame...) is one row written in the request's own transaction, then run by a
queue worker step by step. Code: `App\Support\Outbox\Outbox`, `OutboxSteps`, `App\Jobs\RunOutboxJob`, `outbox:sweep`. Tables: `effect_outbox`, `effect_outbox_steps`.
Design and numbers: `_ops/certificate/gift-send-fast-1120.md`.

## Why

A request that does 70 queries and holds 4 row locks until its commit answers in hundreds of milliseconds and makes every other request on the same rows wait.
The money stays in the request (the conditional debit, the ledger, the log row); the rest is written down and done by a worker. Nothing is lost because the row is
committed or rolled back **with** the money; nothing runs twice because every step writes its own "done" row in the same transaction as its effect.

## Use

```php
// in the request's transaction (it is committed or rolled back with it; the worker is told only after the commit)
Outbox::enqueue('gift_send', $batchKey, ['sender' => $id, 'coins' => $coins], ['exp_sender', 'room_target'], subjectId: $id, queue: 'gift-effects');

// in the owning feature's provider
OutboxSteps::register('gift_send', 'exp_sender', fn (array $payload, string $batchKey) => ..., neverGiveUp: false);
```

* **Same (kind, batch key) twice writes one row**: the batch key is what makes a retried request owe once.
* **A step handler runs inside the transaction that records it done.** It may write its own tables freely; it must not do what a transaction cannot undo
  (a queue push, a call to another server): register those `atMostOnce: true` (claimed first, run outside a transaction, not run again if they died) or do them
  after the commit with a key of their own.
* **`neverGiveUp: true`** for what somebody is owed (a receiver's diamonds): the row stays pending with the backoff cap (5 minutes) and logs `critical` from the 3rd attempt.
  Any other step gives up after `MAX_ATTEMPTS` (8): the row is `failed` and waits for a person: `php artisan outbox:sweep --retry=<id>`.
* A step the row names but nobody registered (its feature is closed) is skipped; the row finishes without it.
* A step that fails does not stop the others; only the failed ones run again on the next attempt.

## Moving parts

* `run(id)`: takes the lease (`status = running`, 60 s) with one conditional UPDATE: a second worker gets `skipped`. A worker that died leaves a row whose lease runs out.
* `outbox:sweep` (every minute): dispatches the rows that are pending and due, or running with an expired lease, once they are 30 s old; deletes `done` rows (and their steps)
  older than 7 days. It only dispatches: the lease is what keeps two workers off one row, so it needs no `SKIP LOCKED` (MariaDB 10.4 has none).
* `outbox:sweep --status`: rows per kind and status. Rows `failed` or `pending` for long are the thing to watch.
* The queue is the row's `queue` column (give a kind its own workers).

## Per-kind options (`OutboxSteps::configure`)

* `connection`: the queue connection the kind's worker listens on (`roomFrames` for the room frames); the sweeper and the wake-up use it too.
* `lease`: seconds a worker holds a row (default 60). Keep it short for an `ordered` kind.
* `ordered`: the rows of one subject run in the order they were written. A row whose turn it is not gives its claim back (`waiting`) and looks again after the lease; the older row, when it settles, tells the next one to a worker at once.
  An older row blocks while it is pending (a retry waiting out its backoff included) and younger than `PENDING_BLOCKS_SECONDS` (60), or running under a live lease; a running row whose lease ran out (a dead worker), a failed or done row never blocks. A waiting row tells an older pending, due row that nobody picked up to a worker (after 2 s) and looks again in 3 s (running blocker: after the lease).
* `atLeastOnce` steps (`OutboxSteps::register(..., atLeastOnce: true)`) run outside a transaction and write their done row after: for a queue push on an after_commit connection, which a transaction would hold back until after the done row.
* A failed attempt schedules its own look at its backoff time (the sweeper stays the net).
* First user: `room_frame` (VoiceRooms, `GiftFrameOutbox`): the frames of a paid gift, written in the transaction that takes the coins, published by the worker after the commit.
