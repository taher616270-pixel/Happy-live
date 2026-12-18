<?php

namespace App\Http\Middleware;

use App\Models\IdempotencyKey;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Generic idempotency guard for endpoints that must run once. Register on a route
 * with `->middleware('idempotent:<endpoint-key>')` — the endpoint key is a
 * logical action name owned by the call site (e.g. 'orders.buy'), not the URL,
 * so a route rename does not break replay lookups for keys already in
 * flight. MUST run after auth:sanctum (needs $request->user()), and should be
 * the LAST middleware on the route so a ban/feature-flag/throttle refusal is
 * never recorded as the answer to a purchase.
 *
 * The client sends `Idempotency-Key` (a value it keeps FIXED across retries
 * of the same purchase attempt).
 * The single INSERT below is the claim: a UNIQUE(user_id, endpoint,
 * idempotency_key) index is the source of truth, exactly like
 * any other one-row-per-operation ledger key.
 * The INSERT runs outside any transaction, so it is committed — and visible
 * to a concurrent duplicate — before the wrapped charge even starts.
 *
 * request_fingerprint covers the input AND the route parameters (an
 * item id may live in the path), so a key reused for a different purchase is
 * rejected with 409, never served the first purchase's response.
 *
 * EVERY outcome is recorded and replayed, 5xx included. A 5xx here does not
 * mean "nothing happened": the charge can commit and something after the
 * commit can still throw (the after-commit throw that tells a paid user it
 * failed). Releasing the key on a 5xx let the app's retry — which by spec
 * carries the same key — run the charge a second time. The retry now gets the
 * same 5xx back; a NEW tap (new key) is a new request, which is exactly the
 * contract the app spec states.
 *
 * A MISSING key does NOT reject by default (config('idempotency.enforce_key'),
 * default false): every already-published app build sends no header, and
 * app builds in the field sit on stale versions for weeks. A missing key is
 * counted per endpoint so IDEMPOTENCY_ENFORCE_KEY can be flipped per
 * deployment once its published build is measured to be sending it.
 *
 * A route whose only caller is a form we serve (the panel) opts into `idempotent:<endpoint-key>,required`: a
 * request without the header is refused with 422, whatever enforce_key says.
 *
 * Header-less requests are unguarded unless the route opts in with a second
 * parameter: `idempotent:<endpoint-key>,headerless`. Then an identical request
 * (same user, same endpoint, same fingerprint) inside
 * idempotency.headerless_window_seconds is refused with 409 instead of being
 * charged again. Opt in ONLY where an identical repeat inside the window is
 * never an intended second purchase — never on an action that
 * is repeated on purpose.
 */
class EnsureIdempotentRequest
{
    private const MAX_KEY_LENGTH = 120;

    private const HEADERLESS_KEY_PREFIX = 'auto:';

    private const CLAIM_ATTEMPTS = 3;

    // how long a running request keeps its key in the cache (inline mode): longer than any request lives
    private const RESERVATION_SECONDS = 60;

    // Far above max_execution_time and innodb_lock_wait_timeout (50s): a
    // header-less claim still 'processing' after this belongs to a dead worker.
    private const STALE_PROCESSING_SECONDS = 300;

    public function handle(Request $request, Closure $next, string $endpoint, ?string $mode = null)
    {
        $user = $request->user();
        if (!$user) {
            return $next($request);
        }

        $key = trim((string) ($request->header('Idempotency-Key') ?: $request->header('X-Idempotency-Key')));

        if ($key === '') {
            if ($mode === 'required') {
                return $this->reject(422, 'Idempotency-Key header is required');
            }

            return $this->handleMissingKey($request, $next, (int) $user->id, $endpoint, $mode === 'headerless');
        }

        if (strlen($key) > self::MAX_KEY_LENGTH || str_starts_with($key, self::HEADERLESS_KEY_PREFIX)) {
            return $this->reject(400, 'invalid Idempotency-Key');
        }

        $fingerprint = $this->fingerprint($request);

        if ($mode === 'inline') {
            return $this->handleInline($request, $next, (int) $user->id, $endpoint, $key, $fingerprint);
        }

        [$claim, $existing] = $this->claim((int) $user->id, $endpoint, $key, $fingerprint, null);

        if (!$claim) {
            if (!$existing) {
                return $this->reject(409, 'duplicate request already in progress, retry shortly');
            }

            if ($existing->request_fingerprint !== $fingerprint) {
                return $this->reject(409, 'idempotency key already used for a different request');
            }

            if ($existing->status !== 'completed') {
                return $this->reject(409, 'duplicate request already in progress, retry shortly');
            }

            return $this->replay($existing);
        }

        return $this->runAndRecord($request, $next, $claim);
    }

    /**
     * `idempotent:<endpoint-key>,inline`: the claim, the work and the recorded answer are ONE transaction, so the key costs no commit of its own
     * (the default mode below writes the claim and the answer outside any transaction: two extra commits on every send, measured at +137ms p50 on
     * the room gift route).
     *
     * A short cache reservation (Cache::add, SET NX on Redis) turns a duplicate that arrives while the first is running into the 409 at once,
     * without touching the database. It is only a courtesy: the guarantee is the UNIQUE(user_id, endpoint, idempotency_key) index, hit by the
     * claim INSERT inside the transaction that also takes the coins. With the reservation gone (the cache flushed, expired or down) a second
     * request still cannot charge twice: its INSERT waits for the first transaction, then fails on the index (first committed: replayed) or
     * succeeds (first rolled back: nothing was charged, so running it is right).
     *
     * A request that throws is ROLLED BACK with its claim, so the key is free and the retry runs from nothing: every write of the request (the
     * charge included) went with it. The exception is a throw AFTER the commit (an after-commit callback): the money is paid, so the answer is
     * recorded as the unknown-outcome 500 (answered as JSON, reported) and never released, as the default mode does. A deadlock victim is run again, up to three times
     * (the nested DB::transaction of the work cannot retry by itself inside this one).
     */
    private function handleInline(Request $request, Closure $next, int $userId, string $endpoint, string $key, string $fingerprint)
    {
        $reservation = 'idem_inline:' . $userId . ':' . $endpoint . ':' . sha1($key);

        try {
            $reserved = Cache::add($reservation, 1, self::RESERVATION_SECONDS);
        } catch (\Throwable $e) {
            $reserved = true; // the reservation store is down: the unique index below is the guard
        }

        if (!$reserved) {
            return $this->answerExisting($this->findClaim($userId, $endpoint, $key), $fingerprint);
        }

        try {
            return $this->runInline($request, $next, $userId, $endpoint, $key, $fingerprint);
        } finally {
            try {
                Cache::forget($reservation);
            } catch (\Throwable $e) {
                // it expires by itself
            }
        }
    }

    private function runInline(Request $request, Closure $next, int $userId, string $endpoint, string $key, string $fingerprint)
    {
        for ($attempt = 1; ; $attempt++) {
            $level = DB::transactionLevel();
            DB::beginTransaction();

            try {
                try {
                    $claim = IdempotencyKey::create([
                        'user_id' => $userId,
                        'endpoint' => $endpoint,
                        'idempotency_key' => $key,
                        'request_fingerprint' => $fingerprint,
                        'status' => 'processing',
                    ]);
                } catch (UniqueConstraintViolationException $e) {
                    $this->rollBackTo($level);

                    return $this->answerExisting($this->findClaim($userId, $endpoint, $key), $fingerprint);
                }

                $response = $next($request);

                // The router's pipeline turns an exception thrown below this layer into the 500 response and attaches the exception to it, so a throw
                // never arrives here as a throw. A server error is a throw for this guard: the request rolls back with its claim (the key is free) and a
                // deadlock is run again. A 4xx (a refusal, a validation error) is an answer like any other and is recorded.
                if ($response->getStatusCode() >= 500 && ($response->exception ?? null) instanceof \Throwable) {
                    throw $response->exception;
                }

                $content = $response->getContent();
                $claim->update([
                    'status' => 'completed',
                    'response_status' => $response->getStatusCode(),
                    'response_body' => $content === false ? null : $content,
                ]);
            } catch (\Throwable $e) {
                $this->rollBackTo($level);

                if ($attempt < self::CLAIM_ATTEMPTS && $this->isDeadlock($e)) {
                    continue;
                }

                throw $e;
            }

            try {
                DB::commit();
            } catch (\Throwable $e) {
                if (DB::transactionLevel() > $level) {
                    $this->rollBackTo($level);

                    throw $e;
                }

                // committed, then an after-commit callback threw: the work is done and paid, so the answer is recorded as the unknown outcome
                // and the person gets that answer as JSON (never a raw 500: the app reads this body)
                $body = [
                    'success' => false,
                    'code' => 0,
                    'errorCode' => 0,
                    'message' => __('the original request failed with an unknown outcome; check the result before sending it again'),
                    'data' => null,
                ];
                IdempotencyKey::where('user_id', $userId)->where('endpoint', $endpoint)->where('idempotency_key', $key)->update([
                    'status' => 'completed',
                    'response_status' => 500,
                    'response_body' => json_encode($body),
                ]);
                report($e);

                return new JsonResponse($body, 500);
            }

            return $response;
        }
    }

    /** the answer to a key somebody already holds: the stored response, or the 409s of the default mode */
    private function answerExisting(?IdempotencyKey $existing, string $fingerprint)
    {
        if (!$existing || $existing->status !== 'completed') {
            return $this->reject(409, 'duplicate request already in progress, retry shortly');
        }

        if ($existing->request_fingerprint !== $fingerprint) {
            return $this->reject(409, 'idempotency key already used for a different request');
        }

        return $this->replay($existing);
    }

    private function findClaim(int $userId, string $endpoint, string $key): ?IdempotencyKey
    {
        return IdempotencyKey::where('user_id', $userId)->where('endpoint', $endpoint)->where('idempotency_key', $key)->first();
    }

    private function rollBackTo(int $level): void
    {
        try {
            DB::rollBack($level);
        } catch (\Throwable $e) {
            // the connection is gone (a deadlock victim, a dropped link): the server already rolled the transaction back
        }
    }

    private function isDeadlock(\Throwable $e): bool
    {
        return \App\Support\DeadlockError::is($e);
    }

    private function handleMissingKey(Request $request, Closure $next, int $userId, string $endpoint, bool $headerlessGuard)
    {
        // Metrics must never be able to block or fail a charge: a broken cache
        // backend degrades to "no telemetry", not "no purchases". A counter,
        // not a log line: the hottest write in the product is
        // every published build hits this branch on every send.
        try {
            Cache::increment('idempotency_missing_key:' . $endpoint);
        } catch (\Throwable $e) {
            // swallow — see above
        }

        if (config('idempotency.enforce_key', false)) {
            return $this->reject(428, 'Idempotency-Key header is required');
        }

        $window = (int) config('idempotency.headerless_window_seconds', 10);

        if (!$headerlessGuard || $window <= 0) {
            return $next($request);
        }

        $fingerprint = $this->fingerprint($request);

        [$claim, $existing] = $this->claim(
            $userId,
            $endpoint,
            self::HEADERLESS_KEY_PREFIX . $fingerprint,
            $fingerprint,
            Carbon::now()->subSeconds($window)
        );

        if (!$claim) {
            if ($existing && $existing->status !== 'completed') {
                return $this->reject(409, 'duplicate request already in progress, retry shortly');
            }

            return $this->reject(
                409,
                'an identical request was just processed; wait a few seconds and check the result of the first request before trying again'
            );
        }

        return $this->runAndRecord($request, $next, $claim);
    }

    /**
     * @return array{0: ?IdempotencyKey, 1: ?IdempotencyKey} [the claim this
     *         request now owns, or the row that already holds the key]
     */
    private function claim(int $userId, string $endpoint, string $key, string $fingerprint, ?Carbon $expiresBefore): array
    {
        $existing = null;

        for ($attempt = 0; $attempt < self::CLAIM_ATTEMPTS; $attempt++) {
            try {
                return [IdempotencyKey::create([
                    'user_id' => $userId,
                    'endpoint' => $endpoint,
                    'idempotency_key' => $key,
                    'request_fingerprint' => $fingerprint,
                    'status' => 'processing',
                ]), null];
            } catch (UniqueConstraintViolationException $e) {
                // the key is taken — find out by whom, below
            }

            $existing = IdempotencyKey::where('user_id', $userId)
                ->where('endpoint', $endpoint)
                ->where('idempotency_key', $key)
                ->first();

            // Gone between the failed insert and this read (pruned, or an
            // expired header-less row another request just cleared). Claim
            // again rather than run unguarded.
            if (!$existing) {
                continue;
            }

            // A header-less claim only blocks inside its window; after it an
            // identical request runs again. Delete by id: if two late
            // requests race here, the second delete hits nothing and the
            // loser's next insert collides with the winner's fresh row.
            if ($expiresBefore && $this->headerlessClaimExpired($existing, $expiresBefore)) {
                IdempotencyKey::whereKey($existing->id)->delete();
                $existing = null;
                continue;
            }

            return [null, $existing];
        }

        return [null, $existing];
    }

    /**
     * A COMPLETED header-less claim expires with the window. A claim still
     * PROCESSING does not: that charge is still running (e.g. waiting on the
     * buyer's row lock), and freeing its key would let the identical repeat
     * charge alongside it. Only once it is older than any request can live is
     * it treated as a dead worker's leftover, so it cannot block a later
     * identical purchase until the prune.
     */
    private function headerlessClaimExpired(IdempotencyKey $existing, Carbon $expiresBefore): bool
    {
        if (!$existing->created_at) {
            return false;
        }

        if ($existing->status === 'completed') {
            return $existing->created_at->lt($expiresBefore);
        }

        return $existing->created_at->lt(Carbon::now()->subSeconds(self::STALE_PROCESSING_SECONDS));
    }

    private function runAndRecord(Request $request, Closure $next, IdempotencyKey $claim)
    {
        try {
            $response = $next($request);
        } catch (\Throwable $e) {
            // Outcome unknown — the charge may have committed before the
            // throw. Recorded, never released: see the class note on 5xx.
            $claim->update([
                'status' => 'completed',
                'response_status' => 500,
                'response_body' => json_encode([
                    'success' => false,
                    'code' => 0,
                    'errorCode' => 0,
                    'message' => __('the original request failed with an unknown outcome; check the result before sending it again'),
                    'data' => null,
                ]),
            ]);

            throw $e;
        }

        $content = $response->getContent();

        $claim->update([
            'status' => 'completed',
            'response_status' => $response->getStatusCode(),
            'response_body' => $content === false ? null : $content,
        ]);

        return $response;
    }

    private function replay(IdempotencyKey $existing): Response
    {
        $body = (string) ($existing->response_body ?? '');
        json_decode($body);
        $isJson = $body !== '' && json_last_error() === JSON_ERROR_NONE;

        return new HttpResponse($body, $existing->response_status ?? 200, [
            'Content-Type' => $isJson ? 'application/json' : 'text/plain; charset=UTF-8',
            'Idempotent-Replayed' => 'true',
        ]);
    }

    /**
     * Input plus route parameters, keys sorted so the hash depends on the
     * purchase and not on the order a client happened to serialize it in.
     */
    private function fingerprint(Request $request): string
    {
        $route = $request->route();

        $payload = [
            'input' => $request->except(['idempotency_key']),
            'route' => $route ? $route->originalParameters() : [],
        ];

        return hash('sha256', json_encode($this->sortKeys($payload)));
    }

    private function sortKeys(array $value): array
    {
        ksort($value);

        foreach ($value as $k => $v) {
            if (is_array($v)) {
                $value[$k] = $this->sortKeys($v);
            }
        }

        return $value;
    }

    private function reject(int $status, string $message): JsonResponse
    {
        return new JsonResponse([
            'success' => false,
            'code' => 0,
            'errorCode' => 0,
            'message' => $message,
            'data' => null,
        ], $status);
    }
}
