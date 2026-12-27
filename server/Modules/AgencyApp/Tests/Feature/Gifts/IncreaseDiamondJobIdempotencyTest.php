<?php

namespace Modules\AgencyApp\Tests\Feature\Gifts;

use Modules\AgencyApp\Jobs\IncreaseDiamondJob;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * PHPUnit\Framework\AssertionFailedError extends \RuntimeException, so a
 * `catch (\RuntimeException)` around a `$this->fail()`/assertion swallows it
 * silently (Yusuf's review of #364 - see CoinLogDispatchClaimAtomicWithWriteTest's
 * own docblock). A dedicated exception that does not extend \RuntimeException
 * or anything PHPUnit itself throws.
 */
class SimulatedCrashAfterIncrement extends \Exception
{
}

/**
 * voice-room/meow-live-backend#392: IncreaseDiamondJob::handle() ->
 * incrementMonthlyDiamond() was a plain accumulating UPSERT with no dedup -
 * the supervisor file already ran the increment-diamond queue at
 * --tries=2 (#368), so a worker killed right after the increment committed
 * but before it could ack the queue caused a real, live retry that
 * double-counted a host's monthly diamonds.
 *
 * Fixed the same way as LogUserCoinProfit/LogUserCumulativeCoinProfit
 * (#212, hardened by #364): a dispatch-key claim, fixed once at dispatch
 * time (UpdateUserWhenSendGift), inserted and committed in the SAME
 * transaction as the increment.
 */
class IncreaseDiamondJobIdempotencyTest extends TestCase
{
    use \Modules\Gifts\Tests\Support\CleansCommittedGiftRows;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('This ordering only exists on a real DB connection with transactions.');
        }
    }

    private function receivedDiamonds(int $userId, int $month, int $year): int
    {
        return (int) (DB::table('monthly_diamond_receives')
            ->where('user_id', $userId)
            ->where('month', $month)
            ->where('year', $year)
            ->value('monthly_diamond_received') ?? 0);
    }

    /**
     * THE test #392 asked for: a REAL execution, applying the increment for
     * real, followed by a REAL re-run of the identical job (same
     * dispatch key) - exactly what a queue redelivery after a lost ack
     * looks like from the job's own perspective. The diamonds must be
     * counted exactly once.
     */
    public function test_a_real_retry_after_the_increment_already_committed_counts_the_diamonds_once(): void
    {
        $user = User::factory()->create();
        $dispatchKey = (string) \Illuminate\Support\Str::uuid();
        $sentAt = now()->getTimestamp();
        $month = (int) now()->month;
        $year = (int) now()->year;

        $first = new IncreaseDiamondJob($user->id, 500, $sentAt, 0, $dispatchKey);
        $first->handle();

        $this->assertSame(
            500,
            $this->receivedDiamonds($user->id, $month, $year),
            'precondition: the first, real run applies the increment.'
        );

        // The retry: a NEW job instance (exactly what queue redelivery
        // constructs from the same serialized payload), same dispatch key.
        $retry = new IncreaseDiamondJob($user->id, 500, $sentAt, 0, $dispatchKey);
        $retry->handle();

        $this->assertSame(
            500,
            $this->receivedDiamonds($user->id, $month, $year),
            'THE FIX voice-room/meow-live-backend#392: a real retry of the same dispatch key must not '
            . 'double-count the diamonds - still 500, not 1000.'
        );

        $this->assertSame(
            1,
            DB::table('increase_diamond_dispatch_claims')->where('dispatch_key', $dispatchKey)->count(),
            'exactly one claim row for this dispatch key, however many times the job actually ran.'
        );
    }

    /**
     * A crash while the claim and the increment are both still uncommitted
     * (worker killed mid-transaction) must roll both back together - never
     * leave a claim with no increment behind it, which would silently and
     * permanently lose that gift's diamonds on every future retry.
     *
     * DB::listen() fires AFTER a statement executes, not before it (raw
     * DB::statement() here has no Eloquent model event to hook into the way
     * CoinLogDispatchClaimAtomicWithWriteTest's `creating` hook does) - so
     * this throws the instant AFTER the raw increment statement runs, still
     * inside the same open transaction as the claim. The outcome under test
     * (does the whole transaction roll back together) is identical either
     * way: MySQL rolls back every statement in an uncommitted transaction
     * when it aborts, regardless of which one ran last.
     */
    public function test_a_crash_while_the_claim_and_increment_are_still_uncommitted_leaves_nothing_behind_and_a_retry_applies_it(): void
    {
        $user = User::factory()->create();
        $dispatchKey = (string) \Illuminate\Support\Str::uuid();
        $sentAt = now()->getTimestamp();
        $month = (int) now()->month;
        $year = (int) now()->year;

        DB::listen(function ($query) use (&$shouldCrash) {
            if ($shouldCrash && str_contains($query->sql, 'monthly_diamond_receives')) {
                throw new SimulatedCrashAfterIncrement('simulated crash: worker killed while the claim and the increment are still uncommitted');
            }
        });

        $shouldCrash = true;
        $job = new IncreaseDiamondJob($user->id, 500, $sentAt, 0, $dispatchKey);

        $threw = false;
        try {
            $job->handle();
        } catch (SimulatedCrashAfterIncrement $e) {
            $threw = true;
        }
        $this->assertTrue($threw, 'the crash must propagate out of handle() - a swallowed crash is a silently lost increment with no retry and no failed_jobs entry.');

        // The crash already did its job (proven above); leaving the flag on
        // would also blow up the SELECTs below, which merely read the same
        // table the listener is watching - not a second crash to simulate.
        $shouldCrash = false;

        $this->assertSame(
            0,
            DB::table('increase_diamond_dispatch_claims')->where('dispatch_key', $dispatchKey)->count(),
            'the claim must be rolled back along with the increment it never actually committed with.'
        );
        $this->assertSame(0, $this->receivedDiamonds($user->id, $month, $year));

        // The retry: same key, crash already disabled above.
        $job->handle();

        $this->assertSame(500, $this->receivedDiamonds($user->id, $month, $year));
        $this->assertSame(1, DB::table('increase_diamond_dispatch_claims')->where('dispatch_key', $dispatchKey)->count());
    }

    /**
     * voice-room/meow-live-backend#392: "watch out for jobs already sitting
     * in the queue at deploy time - dispatched before this fix, with no
     * dispatch key at all". A job serialized under the OLD constructor
     * signature unserializes with $dispatchKey defaulting to null (the
     * property's own class-level default) and must still run normally, not
     * throw.
     */
    public function test_a_job_with_no_dispatch_key_still_applies_the_increment(): void
    {
        $user = User::factory()->create();
        $sentAt = now()->getTimestamp();
        $month = (int) now()->month;
        $year = (int) now()->year;

        // No DatabaseTransactions on this class (real commits are the point
        // of the other two tests), so the claims table accumulates rows
        // across test methods in the same run - assert the delta this test
        // itself produces, not an absolute count.
        $claimsBefore = DB::table('increase_diamond_dispatch_claims')->count();

        // Exactly what an old, already-queued job unserializes as: the
        // 5th constructor argument absent entirely.
        $job = new IncreaseDiamondJob($user->id, 500, $sentAt, 0);
        $job->handle();

        $this->assertSame(
            500,
            $this->receivedDiamonds($user->id, $month, $year),
            'a pre-existing queued job with no dispatch key must still apply its increment normally.'
        );
        $this->assertSame(
            0,
            DB::table('increase_diamond_dispatch_claims')->count() - $claimsBefore,
            'a null-key job must not touch the claims table at all - unguarded, exactly as before this fix.'
        );
    }
}
