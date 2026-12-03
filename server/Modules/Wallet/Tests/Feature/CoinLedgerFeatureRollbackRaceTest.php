<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The first caller of a feature movement key rolls back while six others wait for the same key: exactly one of the waiters writes the operation, the others answer
 * it, and none of them is cancelled by a deadlock (the claim of the key takes its exclusive lock at once; a plain insert that fails on the duplicate holds a shared lock
 * first and the waiters then deadlock on each other). Real processes; the committed rows stay (the ledger refuses DELETE), so each round has its own account.
 */
class CoinLedgerFeatureRollbackRaceTest extends TestCase
{
    private const WORKER = 'Modules/Wallet/Tests/Support/coin_ledger_feature_rollback_worker.php';

    private const WAITERS = 6;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs real row locks (MySQL/MariaDB).');
        }
    }

    /** @return array{0:string,1:list<string>} what the holder printed, what each waiter printed */
    private function round(string $account, string $key, string $waiterMode): array
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'clfrb-' . uniqid();
        mkdir($dir);
        $default = (string) config('database.default');
        $c = (array) config("database.connections.{$default}");
        $env = array_merge(getenv(), ['APP_ENV' => (string) config('app.env'), 'DB_CONNECTION' => $default]);
        foreach (['DB_DATABASE' => 'database', 'DB_HOST' => 'host', 'DB_PORT' => 'port', 'DB_USERNAME' => 'username', 'DB_PASSWORD' => 'password'] as $name => $setting) {
            if (isset($c[$setting])) {
                $env[$name] = (string) $c[$setting];
            }
        }
        $start = function (string $mode, int $n) use ($account, $key, $dir, $env): array {
            $out = $dir . DIRECTORY_SEPARATOR . "out-{$mode}{$n}.txt";
            $proc = proc_open([PHP_BINARY, base_path(self::WORKER), $mode, $account, $key, $dir, (string) $n], [0 => ['pipe', 'r'], 1 => ['file', $out, 'w'], 2 => ['file', $dir . DIRECTORY_SEPARATOR . "err-{$mode}{$n}.txt", 'w']], $pipes, base_path(), $env);

            return ['proc' => $proc, 'pipes' => $pipes, 'out' => $out];
        };
        $procs = ['holder' => $start('holder', 0)];
        for ($n = 1; $n <= self::WAITERS; $n++) {
            $procs["waiter{$n}"] = $start($waiterMode, $n);
        }
        $this->waitFor(fn () => count(glob($dir . DIRECTORY_SEPARATOR . 'started*') ?: []) === self::WAITERS, 90);
        usleep(1_500_000);
        touch($dir . DIRECTORY_SEPARATOR . 'release');

        $answers = [];
        foreach ($procs as $name => $p) {
            $this->waitFor(fn () => ! (proc_get_status($p['proc'])['running'] ?? false), 60);
            foreach ($p['pipes'] as $pipe) {
                is_resource($pipe) && fclose($pipe);
            }
            proc_close($p['proc']);
            $answers[$name] = trim((string) @file_get_contents($p['out']));
        }
        foreach (glob($dir . DIRECTORY_SEPARATOR . '*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($dir);

        return [$answers['holder'], array_values(array_filter($answers, fn ($k) => $k !== 'holder', ARRAY_FILTER_USE_KEY))];
    }

    private function waitFor(callable $condition, int $seconds): void
    {
        $until = microtime(true) + $seconds;
        while (! $condition() && microtime(true) < $until) {
            usleep(50_000);
        }
    }

    public function test_only_a_deadlock_is_run_again_a_lock_wait_timeout_is_thrown_at_once(): void
    {
        $isDeadlock = new \ReflectionMethod(\Modules\Wallet\Services\Ledger\CoinLedger::class, 'isDeadlock');
        $make = function (int $driverCode): \Illuminate\Database\QueryException {
            $pdo = new \PDOException('driver error');
            $pdo->errorInfo = ['40001', $driverCode, 'driver error'];

            return new \Illuminate\Database\QueryException('mysql', 'insert', [], $pdo);
        };

        $this->assertTrue($isDeadlock->invoke(null, $make(1213)), 'a deadlock is run again');
        $this->assertTrue($isDeadlock->invoke(null, new \Illuminate\Database\DeadlockException('deadlock')));
        $this->assertFalse($isDeadlock->invoke(null, $make(1205)), 'a lock wait timeout is not');
        $this->assertFalse($isDeadlock->invoke(null, new \RuntimeException('other')));
    }

    /** @return array{0:mixed,1:int} what the run answered or threw, and how many times it ran */
    private function runAgain(int $deadlocks, int $attempts, ?\Throwable $other = null): array
    {
        $method = new \ReflectionMethod(\Modules\Wallet\Services\Ledger\CoinLedger::class, 'runAgainOnDeadlock');
        $calls = 0;
        $run = function () use (&$calls, $deadlocks, $other): string {
            $calls++;
            if ($other !== null) {
                throw $other;
            }
            if ($calls <= $deadlocks) {
                throw new \Illuminate\Database\DeadlockException('deadlock');
            }

            return 'written';
        };
        try {
            $answer = $method->invoke(null, $run, $attempts);
        } catch (\Throwable $failure) {
            $answer = $failure;
        }

        return [$answer, $calls];
    }

    public function test_a_deadlock_is_run_again_the_number_of_times_the_call_has_and_nothing_else_is(): void
    {
        $all = 6;
        $this->assertSame($all, \Modules\Wallet\Services\Ledger\CoinLedger::FEATURE_ATTEMPTS, 'six attempts: a call that owns its transaction takes turns with five others');

        $this->assertSame(['written', $all], $this->runAgain($all - 1, $all), 'the last attempt is allowed to succeed');
        [$gave, $calls] = $this->runAgain($all, $all);
        $this->assertInstanceOf(\Illuminate\Database\DeadlockException::class, $gave, 'one more deadlock than attempts is thrown');
        $this->assertSame($all, $calls);
        [$gave, $calls] = $this->runAgain(5, 1);
        $this->assertInstanceOf(\Illuminate\Database\DeadlockException::class, $gave);
        $this->assertSame(1, $calls, 'inside a transaction of the caller it is never run again here');
        $pdo = new \PDOException('lock wait timeout');
        $pdo->errorInfo = ['HY000', 1205, 'Lock wait timeout exceeded'];
        [$gave, $calls] = $this->runAgain(0, $all, new \Illuminate\Database\QueryException('mysql', 'insert', [], $pdo));
        $this->assertInstanceOf(\Illuminate\Database\QueryException::class, $gave);
        $this->assertSame(1, $calls, 'a lock wait timeout is thrown at the first time');
        [, $calls] = $this->runAgain(0, $all, new \RuntimeException('other'));
        $this->assertSame(1, $calls);
    }

    public function test_when_the_first_caller_rolls_back_the_waiters_take_turns_and_one_operation_is_written(): void
    {
        // the waiters call recordFeature with no transaction of their own around it (it runs again after a deadlock), or inside a transaction of theirs that they run again
        foreach (['waiter', 'waiter_tx', 'waiter'] as $round => $waiterMode) {
            $account = 'pool:rb' . bin2hex(random_bytes(4));
            $key = 'k' . bin2hex(random_bytes(6));

            [$holder, $waiters] = $this->round($account, $key, $waiterMode);

            $this->assertSame('ROLLED', $holder, "round $round");
            $this->assertCount(self::WAITERS, array_filter($waiters, fn (string $a) => str_starts_with($a, 'DONE ')), "round $round, no waiter is cancelled: " . json_encode($waiters));
            $this->assertCount(1, array_unique($waiters), "round $round, they all answer the one operation: " . json_encode($waiters));
            $legs = DB::table('f_wallet__coin_ledger')->where('account_ref', $account)->where('idempotency_key', $key)->get();
            $this->assertCount(1, $legs, "round $round, one operation under the key");
            $this->assertSame(0, (int) DB::table('f_wallet__coin_ledger')->where('txn_id', $legs[0]->txn_id)->sum('amount'));
            $this->assertSame(500, (int) DB::table('f_wallet__coin_ledger')->where('account_ref', $account)->sum('amount'), "round $round, the rolled back operation left nothing");
        }
    }
}
