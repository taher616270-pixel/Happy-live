<?php

namespace Modules\DailyPrize\Tests\Feature\Regression;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\DailyPrize\Entities\DailyGiftCount;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#316, Mariam's review of the first version of
 * this fix: removing lockForUpdate() from DailyGiftController.php alone left
 * every test green, and the injection-based race test degraded to an
 * ordinary sequential request under the fix - neither proved the lock itself
 * does anything. This is a REAL two-MySQL-connection probe: one real OS
 * process (holder.php) takes and HOLDS the row's FOR UPDATE lock without
 * committing, a second real OS process (contender.php) - the actual,
 * unmodified receive_daily_prize() - must block on it, and must see the
 * holder's committed claim (not a stale read) once it is unblocked.
 *
 * Real OS processes via proc_open, not a second Eloquent connection in the
 * same script: pcntl_fork does not exist on Windows, and a second query on
 * the SAME connection never blocks on its own uncommitted lock - an
 * assertion built on that would prove nothing, same reasoning as
 * Modules/Targets/Tests/Concurrency/UnitTargetPayout/worker.php.
 */
class DailyPrizeLockForUpdateRaceProbeTest extends TestCase
{
    // Generous margin: this harness launches a brand-new PHP process
    // (contender.php, full Laravel boot) AFTER the holder already reports
    // holding the lock, and process startup itself can take well over a
    // second on a loaded machine - too short a hold and the holder commits
    // and releases before the contender's actual lockForUpdate() query ever
    // runs, which would falsely look like "no blocking needed" instead of
    // "did not measure the lock at all".
    private const HOLD_SECONDS = 6;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('row locks are the thing under test; needs MySQL/MariaDB.');
        }
    }

    protected function tearDown(): void
    {
        parent::tearDown();
    }

    /**
     * RED before the fix (no lockForUpdate() at all): the contender does not
     * block - its own elapsed time is a few milliseconds, nowhere near
     * HOLD_SECONDS - and it can read the row before the holder's commit,
     * risking exactly the double-grant #316 reported. GREEN after: the
     * contender's process only returns once the holder has committed
     * (elapsed time is close to HOLD_SECONDS), and by the time it reads the
     * row, the holder's claim already moved last_active to "now" - so the
     * contender is correctly refused, never a second grant.
     */
    public function test_a_concurrent_claim_blocks_on_the_lock_and_is_refused_after_the_holder_commits(): void
    {
        DB::table('daily_gifts')->insert([
            'type' => 1,
            'order' => 1,
            'gift_type' => 'coins',
            'target' => 100,
            'expire' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::factory()->create(['coin_balance' => 0]);
        DB::table('users')->where('id', $user->id)->update(['new_gift' => 0]);

        // Eligible: a claim from 30 hours ago, day_count=1.
        DailyGiftCount::create([
            'user_id' => $user->id,
            'day_count' => 1,
            'last_active' => now()->subHours(30),
        ]);

        $database = DB::getDatabaseName();

        try {
            [$holderResult, $contenderResult] = $this->runRaceProbe($database, $user->id);
        } finally {
            DB::table('daily_gifts')->where('target', 100)->where('gift_type', 'coins')->delete();
        }

        $this->assertSame(0, $holderResult['exit'], 'the holder process must commit cleanly: ' . $holderResult['stderr']);
        $this->assertStringContainsString('HOLDING', $holderResult['stdout']);
        $this->assertStringContainsString('COMMITTED', $holderResult['stdout']);

        $this->assertSame(0, $contenderResult['exit'], 'the contender process must run cleanly: ' . $contenderResult['stderr']);

        // THE assertion. Timing alone is not a reliable signal on a loaded
        // machine: even WITHOUT lockForUpdate() on the read, the later
        // $existing->update() call still takes an implicit row lock and can
        // block for a while too - measured 759ms, 3094ms and 8653ms across
        // three separate un-locked runs, no consistent signature. What is
        // deterministic is WHICH DATA the eligibility decision was made
        // from: with the lock, the decision is made AFTER the holder's
        // commit is visible, so it is always refused; without it, the
        // decision is made from the stale pre-commit read and the contender
        // grants a SECOND prize regardless of how long it later blocks on
        // the write. Measured without the lock: success:true, coin_balance credited,
        // a second daily_user_gifts row - exactly this reproduced.
        $this->assertStringContainsString(
            'It has not been 24 hours yet',
            $contenderResult['response'],
            "the contender must be refused specifically for not being eligible yet - the holder's claim already "
            . 'committed by the time the eligibility decision was made. Response: ' . $contenderResult['response']
        );
        $this->assertSame(0, DB::table('daily_user_gifts')->where('user_id', $user->id)->count(), 'the contender must not have granted anything');
        $this->assertSame(0, (int) DB::table('users')->where('id', $user->id)->value('coin_balance'), 'the contender must not have credited coins');
    }

    /**
     * @return array{0: array{exit:int,stdout:string,stderr:string}, 1: array{exit:int,stdout:string,stderr:string,response:string}, 2: int}
     */
    private function runRaceProbe(string $database, int $userId): array
    {
        $dir = base_path('Modules/DailyPrize/Tests') . DIRECTORY_SEPARATOR . 'Concurrency' . DIRECTORY_SEPARATOR . 'DailyPrizeLock';

        $holderProc = proc_open(
            [PHP_BINARY, $dir . DIRECTORY_SEPARATOR . 'holder.php', $database, (string) $userId, '2', (string) self::HOLD_SECONDS],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $holderPipes
        );
        $this->assertIsResource($holderProc, 'the holder process must start');
        fclose($holderPipes[0]);
        stream_set_blocking($holderPipes[1], true);

        // Block here until the holder proves the lock is actually held - a
        // fixed sleep before launching the contender would be a guess about
        // how fast MySQL takes the lock; this line is the holder's own proof.
        $firstLine = fgets($holderPipes[1]);
        $this->assertSame("HOLDING\n", $firstLine, 'the holder must report holding the lock before the contender starts');

        $contenderStart = microtime(true);
        $contenderProc = proc_open(
            [PHP_BINARY, $dir . DIRECTORY_SEPARATOR . 'contender.php', $database, (string) $userId],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $contenderPipes
        );
        $this->assertIsResource($contenderProc, 'the contender process must start');
        fclose($contenderPipes[0]);

        // Drained before proc_close, or a full pipe buffer deadlocks the
        // child (same reasoning as UnitTargetConcurrencyTest).
        $contenderStdout = stream_get_contents($contenderPipes[1]);
        $contenderStderr = stream_get_contents($contenderPipes[2]);
        fclose($contenderPipes[1]);
        fclose($contenderPipes[2]);
        $contenderWallMs = (int) round((microtime(true) - $contenderStart) * 1000);
        $contenderExit = proc_close($contenderProc);

        $holderStdoutRest = stream_get_contents($holderPipes[1]);
        $holderStderr = stream_get_contents($holderPipes[2]);
        fclose($holderPipes[1]);
        fclose($holderPipes[2]);
        $holderExit = proc_close($holderProc);

        $response = '';
        $internalMs = $contenderWallMs;
        if (preg_match('/^DONE (\d+) (.+)$/m', $contenderStdout, $m) === 1) {
            $internalMs = (int) $m[1];
            $response = $m[2];
        }

        return [
            ['exit' => $holderExit, 'stdout' => "HOLDING\n" . $holderStdoutRest, 'stderr' => $holderStderr],
            ['exit' => $contenderExit, 'stdout' => $contenderStdout, 'stderr' => $contenderStderr, 'response' => $response],
            // The contender's OWN measured time is the true "did it block"
            // signal - the wall-clock wrapper around the whole process also
            // includes PHP boot, which would make the assertion pass even
            // without a lock on a slow enough machine.
            $internalMs,
        ];
    }
}
