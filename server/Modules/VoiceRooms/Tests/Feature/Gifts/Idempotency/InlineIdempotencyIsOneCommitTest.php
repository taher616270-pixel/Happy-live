<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts\Idempotency;

use App\Http\Middleware\EnsureIdempotentRequest;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * `idempotent:gift.send,inline`: the claim, the charge and the recorded answer are ONE transaction (the default mode wrote the claim and the
 * answer outside any transaction: two commits on every send, +137ms p50 measured on appgo-test, 2026-11-20).
 *
 * The middleware is driven directly with a closure that takes coins the way the gift does, so each property is read off the database:
 * at what transaction level every statement ran, what is left after a throw, what a second request with the same key charges.
 *
 * DatabaseTransactions wraps the test, so "inside the request's transaction" is read as a level ABOVE the level the test started at.
 * Truly simultaneous requests are not reproduced (one connection): the states a concurrent duplicate observes are, and that the claim
 * INSERT serializes two real ones is the UNIQUE index's job (RoomPurchaseRoutesAreIdempotentTest drives it through the whole route).
 */
class InlineIdempotencyIsOneCommitTest extends TestCase
{
    use DatabaseTransactions;

    private const START = 1000;

    private const PRICE = 100;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->user = User::factory()->create(['notification_id' => null, 'coin_balance' => self::START]);
    }

    private function request(string $key = 'k1', array $body = ['a' => 1]): Request
    {
        $request = Request::create('/probe', 'POST', $body);
        $request->headers->set('Idempotency-Key', $key);
        $request->setUserResolver(fn () => $this->user);

        return $request;
    }

    private function through(Request $request, ?\Closure $work = null)
    {
        $work ??= $this->charge(...);

        return app(EnsureIdempotentRequest::class)->handle($request, $work, 'gift.send', 'inline');
    }

    /** the work of a gift at its smallest: the conditional debit */
    private function charge(Request $request)
    {
        $took = DB::table('users')->where('id', $this->user->id)->where('coin_balance', '>=', self::PRICE)->decrement('coin_balance', self::PRICE);

        return response()->json(['success' => (bool) $took, 'n' => random_int(1, PHP_INT_MAX)]);
    }

    private function balance(): int
    {
        return (int) DB::table('users')->where('id', $this->user->id)->value('coin_balance');
    }

    private function claims(): int
    {
        return DB::table('idempotency_keys')->where('user_id', $this->user->id)->count();
    }

    public function test_the_claim_the_charge_and_the_answer_are_written_in_one_transaction(): void
    {
        $base = DB::transactionLevel();
        $seen = [];
        DB::listen(function ($query) use (&$seen) {
            if (preg_match('/^\s*(insert into|update)\s+[`"]?(idempotency_keys|users)[`"]?/i', $query->sql, $m)) {
                $seen[] = [strtolower($m[1]) . ' ' . $m[2], DB::transactionLevel()];
            }
        });

        $this->through($this->request());

        $byWrite = [];
        foreach ($seen as [$write, $level]) {
            $byWrite[$write][] = $level;
        }
        $this->assertArrayHasKey('insert into idempotency_keys', $byWrite, 'the claim was never written');
        $this->assertArrayHasKey('update idempotency_keys', $byWrite, 'the answer was never recorded');
        $this->assertArrayHasKey('update users', $byWrite, 'the charge never ran');

        $this->assertGreaterThan($base, $byWrite['insert into idempotency_keys'][0], 'the claim INSERT ran outside a transaction: a commit of its own');
        $this->assertGreaterThan($base, $byWrite['update idempotency_keys'][0], 'the answer UPDATE ran outside a transaction: a commit of its own');
        $this->assertSame($byWrite['update users'][0], $byWrite['insert into idempotency_keys'][0], 'the claim and the charge are not in the same transaction');
        $this->assertSame($byWrite['update users'][0], $byWrite['update idempotency_keys'][0], 'the answer and the charge are not in the same transaction');
    }

    public function test_a_request_that_throws_leaves_no_charge_and_no_claim(): void
    {
        $base = DB::transactionLevel();
        $threw = false;
        try {
            $this->through($this->request(), function (Request $request) {
                $this->charge($request);

                throw new \RuntimeException('after the charge');
            });
        } catch (\RuntimeException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'the exception must still reach the exception handler');
        $this->assertSame($base, DB::transactionLevel(), 'a request that threw left a transaction open');
        $this->assertSame(self::START, $this->balance(), 'the charge of a request that threw stayed');
        $this->assertSame(0, $this->claims(), 'the claim of a request that threw stayed: the retry would be refused');

        $retry = $this->through($this->request());
        $this->assertTrue($retry->getData(true)['success']);
        $this->assertSame(self::START - self::PRICE, $this->balance(), 'the retry of a rolled-back request must run once');
    }

    public function test_the_same_key_twice_charges_once_and_replays_the_first_answer(): void
    {
        $base = DB::transactionLevel();
        $first = $this->through($this->request());
        $second = $this->through($this->request());
        $this->assertSame($base, DB::transactionLevel(), 'the replay of a taken key left a transaction open (the claim INSERT failed inside one)');

        $this->assertSame(self::START - self::PRICE, $this->balance());
        $this->assertSame('true', $second->headers->get('Idempotent-Replayed'));
        $this->assertSame($first->getContent(), $second->getContent(), 'the replay is the first answer, byte for byte');
        $this->assertSame(1, $this->claims());
    }

    public function test_with_the_reservation_gone_the_unique_index_still_stops_the_second_charge(): void
    {
        $base = DB::transactionLevel();
        $this->through($this->request());
        Cache::flush(); // the cache flushed / expired between the two

        $second = $this->through($this->request());
        $this->assertSame($base, DB::transactionLevel(), 'the refused claim INSERT left its transaction open');

        $this->assertSame(self::START - self::PRICE, $this->balance(), 'a flushed reservation let the same key charge twice');
        $this->assertSame('true', $second->headers->get('Idempotent-Replayed'));
    }

    public function test_with_the_cache_down_one_key_still_charges_once(): void
    {
        Cache::partialMock()->shouldReceive('add')->andThrow(new \RuntimeException('redis is down'));

        $this->through($this->request());
        $second = $this->through($this->request());

        $this->assertSame(self::START - self::PRICE, $this->balance(), 'with the cache down the same key charged twice');
        $this->assertSame('true', $second->headers->get('Idempotent-Replayed'));
    }

    public function test_a_duplicate_arriving_while_the_first_runs_is_409_and_writes_nothing(): void
    {
        Cache::put('idem_inline:' . $this->user->id . ':gift.send:' . sha1('k1'), 1, 60); // the first request is running
        $ran = false;

        $response = $this->through($this->request(), function () use (&$ran) {
            $ran = true;

            return response()->json([]);
        });

        $this->assertSame(409, $response->getStatusCode());
        $this->assertFalse($ran, 'the duplicate ran the work');
        $this->assertSame(0, $this->claims());
        $this->assertSame(self::START, $this->balance());
    }

    public function test_the_key_of_a_running_claim_row_is_409_even_with_no_reservation(): void
    {
        $this->through($this->request());
        DB::table('idempotency_keys')->where('user_id', $this->user->id)->update(['status' => 'processing']);
        Cache::flush();

        $response = $this->through($this->request());

        $this->assertSame(409, $response->getStatusCode());
        $this->assertSame(self::START - self::PRICE, $this->balance());
    }

    public function test_the_same_key_with_another_body_is_409(): void
    {
        $this->through($this->request('k1', ['a' => 1]));
        Cache::flush();

        $response = $this->through($this->request('k1', ['a' => 2]));

        $this->assertSame(409, $response->getStatusCode());
        $this->assertStringContainsString('different request', (string) $response->getContent());
        $this->assertSame(self::START - self::PRICE, $this->balance());
    }

    public function test_a_deadlock_victim_runs_again_and_charges_once(): void
    {
        $runs = 0;

        $response = $this->through($this->request(), function (Request $request) use (&$runs) {
            $runs++;
            $this->charge($request);
            if ($runs === 1) {
                $e = new QueryException('mysql', 'update users', [], new \PDOException('Deadlock found when trying to get lock'));
                $e->errorInfo = ['40001', 1213, 'Deadlock found when trying to get lock; try restarting transaction'];

                throw $e;
            }

            return response()->json(['success' => true]);
        });

        $this->assertSame(2, $runs, 'the deadlock victim was not run again');
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(self::START - self::PRICE, $this->balance(), 'the first, rolled-back run must leave no charge behind');
        $this->assertSame(1, $this->claims());
    }

    public function test_a_request_without_the_key_is_not_wrapped_and_writes_no_claim(): void
    {
        $request = Request::create('/probe', 'POST', ['a' => 1]);
        $request->setUserResolver(fn () => $this->user);

        $response = $this->through($request);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(self::START - self::PRICE, $this->balance());
        $this->assertSame(0, $this->claims());
    }

    public function test_a_deadlock_that_keeps_coming_runs_three_times_and_then_reaches_the_handler_with_nothing_left(): void
    {
        $runs = 0;
        $base = DB::transactionLevel();
        $threw = null;

        try {
            $this->through($this->request(), function (Request $request) use (&$runs) {
                $runs++;
                $this->charge($request);

                throw $this->deadlock();
            });
        } catch (\Throwable $e) {
            $threw = $e;
        }

        $this->assertSame(3, $runs, 'a permanent deadlock must be run exactly three times');
        $this->assertNotNull($threw, 'the third deadlock must reach the exception handler');
        $this->assertSame(self::START, $this->balance(), 'a run that ended in a deadlock left its charge');
        $this->assertSame(0, $this->claims());
        $this->assertSame($base, DB::transactionLevel());
    }

    public function test_the_deadlock_laravel_hands_up_from_a_nested_transaction_is_run_again_too(): void
    {
        $runs = 0;

        $response = $this->through($this->request(), function (Request $request) use (&$runs) {
            $runs++;
            $this->charge($request);
            if ($runs === 1) {
                // what a DB::transaction nested in this one throws on a deadlock: the QueryException is its `previous`
                throw new \Illuminate\Database\DeadlockException('Deadlock found when trying to get lock', 0, $this->deadlock());
            }

            return response()->json(['success' => true]);
        });

        $this->assertSame(2, $runs, 'a DeadlockException was not run again');
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(self::START - self::PRICE, $this->balance());
    }

    public function test_a_lock_wait_timeout_is_not_run_again(): void
    {
        $runs = 0;
        $threw = false;

        try {
            $this->through($this->request(), function () use (&$runs) {
                $runs++;

                $e = new QueryException('mysql', 'update users', [], new \PDOException('Lock wait timeout exceeded; try restarting transaction'));
                $e->errorInfo = ['HY000', 1205, 'Lock wait timeout exceeded; try restarting transaction'];

                throw $e;
            });
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw);
        $this->assertSame(1, $runs, 'a request that already waited fifty seconds was run again');
    }

    private function deadlock(): QueryException
    {
        $e = new QueryException('mysql', 'update users', [], new \PDOException('Deadlock found when trying to get lock'));
        $e->errorInfo = ['40001', 1213, 'Deadlock found when trying to get lock; try restarting transaction'];

        return $e;
    }
}
