<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts\Idempotency;

use App\Http\Middleware\EnsureIdempotentRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionCommitting;
use Tests\TestCase;

/**
 * The properties of the inline idempotency that only a REAL commit shows (no wrapping test transaction): the whole request is one commit, and
 * a throw AFTER that commit (an after-commit callback) keeps the paid charge and records the answer as the unknown-outcome 500, never freeing
 * the key (a retry would charge twice).
 *
 * No DatabaseTransactions: the rows are real and removed in tearDown (the user, its claim rows).
 */
class InlineIdempotencyCommitsForRealTest extends TestCase
{
    use \Modules\Gifts\Tests\Support\CleansCommittedGiftRows;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The commit is real: it needs a real DB connection.');
        }
        Cache::flush();
        $this->user = User::factory()->create(['notification_id' => null, 'coin_balance' => 1000]);
    }

    protected function tearDown(): void
    {
        DB::table('idempotency_keys')->where('user_id', $this->user->id)->delete();
        parent::tearDown();
    }

    private function request(): Request
    {
        $request = Request::create('/probe', 'POST', ['a' => 1]);
        $request->headers->set('Idempotency-Key', 'real-1');
        $request->setUserResolver(fn () => $this->user);

        return $request;
    }

    private function through(\Closure $work)
    {
        return app(EnsureIdempotentRequest::class)->handle($this->request(), $work, 'gift.send', 'inline');
    }

    private function take(): void
    {
        DB::table('users')->where('id', $this->user->id)->decrement('coin_balance', 100);
    }

    public function test_the_whole_request_is_one_commit(): void
    {
        // a write that runs with no transaction open is its own commit: the claim and the answer of the default mode were two of them
        $autocommitted = [];
        DB::listen(function ($query) use (&$autocommitted) {
            if (DB::transactionLevel() === 0 && preg_match('/^\s*(insert|update|delete) /i', $query->sql)) {
                $autocommitted[] = substr($query->sql, 0, 60);
            }
        });
        $commits = 0;
        // the event fires for every nested commit too: only the one that leaves no transaction open is a real commit
        Event::listen(TransactionCommitted::class, function (TransactionCommitted $event) use (&$commits) {
            if ($event->connection->transactionLevel() === 0) {
                $commits++;
            }
        });

        $this->through(function () {
            // the work opens its own transaction, as the gift does
            DB::transaction(fn () => $this->take());

            return response()->json(['success' => true]);
        });

        $this->assertSame([], $autocommitted, 'a write ran outside the transaction: a commit of its own');
        $this->assertSame(1, $commits);
        $this->assertSame(900, (int) DB::table('users')->where('id', $this->user->id)->value('coin_balance'));
        $this->assertSame('completed', DB::table('idempotency_keys')->where('user_id', $this->user->id)->value('status'));
    }

    public function test_a_throw_after_the_commit_keeps_the_charge_answers_json_and_never_frees_the_key(): void
    {
        $response = $this->through(function () {
            $this->take();
            DB::afterCommit(function () {
                throw new \RuntimeException('an after-commit callback failed');
            });

            return response()->json(['success' => true]);
        });

        $this->assertSame(500, $response->getStatusCode());
        $this->assertFalse($response->getData(true)['success'], 'the person is told the outcome is unknown, as JSON, not a raw 500 page');
        $this->assertSame(900, (int) DB::table('users')->where('id', $this->user->id)->value('coin_balance'), 'the paid charge must stay');
        $row = DB::table('idempotency_keys')->where('user_id', $this->user->id)->first();
        $this->assertNotNull($row, 'the key was freed: a retry would charge twice');
        $this->assertSame('completed', $row->status);
        $this->assertSame(500, (int) $row->response_status);

        $retry = $this->through(function () {
            $this->take();

            return response()->json(['success' => true]);
        });
        $this->assertSame('true', $retry->headers->get('Idempotent-Replayed'));
        $this->assertSame(900, (int) DB::table('users')->where('id', $this->user->id)->value('coin_balance'));
    }

    public function test_a_commit_that_fails_rolls_the_charge_and_the_claim_back_and_frees_the_key(): void
    {
        // the commit itself fails (the connection, a full disk...): nothing was written, so the key is free and the charge is not there
        Event::listen(TransactionCommitting::class, function () {
            throw new \RuntimeException('the commit failed');
        });

        $threw = false;
        try {
            $this->through(function () {
                $this->take();

                return response()->json(['success' => true]);
            });
        } catch (\RuntimeException $e) {
            $threw = true;
        } finally {
            Event::forget(TransactionCommitting::class);
        }

        $this->assertTrue($threw, 'a failed commit was swallowed');
        $this->assertSame(0, DB::transactionLevel(), 'a failed commit left a transaction open');
        $this->assertSame(1000, (int) DB::table('users')->where('id', $this->user->id)->value('coin_balance'), 'the charge of a commit that failed stayed');
        $this->assertSame(0, DB::table('idempotency_keys')->where('user_id', $this->user->id)->count(), 'the claim of a commit that failed stayed: the retry would be refused');
    }
}
