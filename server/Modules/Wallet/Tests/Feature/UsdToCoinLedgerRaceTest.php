<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Modules\Wallet\Services\Ledger\CoinLedger;
use Tests\TestCase;

/**
 * Eight REAL processes (proc_open), released together by a barrier file, record the SAME conversion (same payer, same reference): one operation of three
 * legs is written and the other seven answer the first one, none of them a deadlock (a lookup of a key that is not there yet takes a gap lock, and eight
 * inserting under it deadlock; the payer's wallet row is locked first). Committed rows: the ledger refuses DELETE, so the test user's rows stay (a ledger row
 * outlives its user by design) and every run uses a fresh reference.
 */
class UsdToCoinLedgerRaceTest extends TestCase
{
    private const WORKER = 'Modules/Wallet/Tests/Support/usd_to_coin_race_worker.php';

    private const PROCESSES = 8;

    private int $userId;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs real row locks (MySQL/MariaDB).');
        }
        $this->userId = DB::table('users')->insertGetId(['name' => 'u2c-race', 'uid' => 'U2C' . random_int(1000000, 9999999), 'type_user' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('users_wallets')->insert(['user_id' => $this->userId, 'balance' => 100, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        DB::table('users_wallets')->where('user_id', $this->userId)->delete();
        parent::tearDown();
    }

    /** @return list<string> what each process printed */
    private function run8(string $ref): array
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'u2c8-' . uniqid();
        mkdir($dir);
        $barrier = $dir . DIRECTORY_SEPARATOR . 'go';
        $default = (string) config('database.default');
        $c = (array) config("database.connections.{$default}");
        $env = array_merge(getenv(), ['APP_ENV' => (string) config('app.env'), 'DB_CONNECTION' => $default, 'TWO_PROCESS_RACE_BARRIER' => $barrier]);
        foreach (['DB_DATABASE' => 'database', 'DB_HOST' => 'host', 'DB_PORT' => 'port', 'DB_USERNAME' => 'username', 'DB_PASSWORD' => 'password'] as $name => $key) {
            if (isset($c[$key])) {
                $env[$name] = (string) $c[$key];
            }
        }
        $procs = [];
        for ($i = 0; $i < self::PROCESSES; $i++) {
            $out = $dir . DIRECTORY_SEPARATOR . "out{$i}.txt";
            $ready = $dir . DIRECTORY_SEPARATOR . "ready{$i}";
            $cmd = [PHP_BINARY, base_path(self::WORKER), (string) $this->userId, '10', '90000', $ref];
            $procs[$i] = [
                'proc' => proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', $out, 'w'], 2 => ['file', $dir . DIRECTORY_SEPARATOR . "err{$i}.txt", 'w']], $pipes, base_path(), array_merge($env, ['TWO_PROCESS_RACE_READY' => $ready])),
                'pipes' => $pipes, 'out' => $out, 'ready' => $ready,
            ];
        }
        $deadline = microtime(true) + 90;
        while (microtime(true) < $deadline) {
            if (count(array_filter($procs, fn ($p) => file_exists($p['ready']))) === self::PROCESSES) {
                break;
            }
            usleep(100_000);
        }
        touch($barrier);
        $answers = [];
        foreach ($procs as $p) {
            $limit = microtime(true) + 60;
            while (microtime(true) < $limit && (proc_get_status($p['proc'])['running'] ?? false)) {
                usleep(50_000);
            }
            foreach ($p['pipes'] as $pipe) {
                is_resource($pipe) && fclose($pipe);
            }
            proc_close($p['proc']);
            $answers[] = trim((string) @file_get_contents($p['out']));
        }
        foreach (glob($dir . DIRECTORY_SEPARATOR . '*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($dir);

        return $answers;
    }

    public function test_eight_processes_with_one_reference_write_one_operation_and_none_deadlocks(): void
    {
        // several rounds, each with a fresh reference: one round can get lucky with the timing
        for ($round = 0; $round < 4; $round++) {
            $ref = 'r' . uniqid() . $round;

            $answers = $this->run8($ref);

            $this->assertCount(self::PROCESSES, array_filter($answers, fn (string $a) => str_starts_with($a, 'DONE ')), "round $round: " . json_encode($answers));
            $this->assertCount(1, array_unique($answers), "round $round, all of them answer the first operation: " . json_encode($answers));
            $legs = DB::table(CoinLedger::TABLE)->where('ref_type', 'race')->where('ref_id', $ref)->get();
            $this->assertCount(3, $legs, "round $round: one operation of three legs");
            $this->assertSame(0, (int) $legs->sum('amount'));
        }
    }
}
