<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Six REAL processes (proc_open), released together by a barrier file, record the SAME feature movement (same account, same key): exactly one operation of two legs
 * is written and the other five answer the first one, none of them a deadlock or a failure. Committed rows (the processes are other connections): the ledger refuses
 * DELETE, so the rows stay, which is why every run uses its own account name.
 */
class CoinLedgerFeatureRaceTest extends TestCase
{
    private const WORKER = 'Modules/Wallet/Tests/Support/coin_ledger_feature_race_worker.php';

    private const PROCESSES = 6;

    private string $account = '';

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs real row locks (MySQL/MariaDB).');
        }
        $this->account = 'pool:race' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        parent::tearDown();
    }

    /** @return list<string> what each process printed */
    private function run8(string $ref): array
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pcr8-' . uniqid();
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
            $cmd = [PHP_BINARY, base_path(self::WORKER), $this->account, $ref];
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

    public function test_six_processes_with_one_key_write_one_operation_and_none_fails(): void
    {
        for ($round = 0; $round < 4; $round++) {
            $ref = 'k' . bin2hex(random_bytes(6));

            $answers = $this->run8($ref);

            $this->assertCount(self::PROCESSES, array_filter($answers, fn (string $a) => str_starts_with($a, 'DONE ')), "round $round: " . json_encode($answers));
            $this->assertCount(1, array_unique($answers), "round $round: all of them answer the first operation: " . json_encode($answers));
            $legs = DB::table('f_wallet__coin_ledger')->where('account_ref', $this->account)->where('idempotency_key', $ref)->get();
            $this->assertCount(1, $legs, "round $round: one leg of the account under the key");
            $all = DB::table('f_wallet__coin_ledger')->where('txn_id', $legs[0]->txn_id)->get();
            $this->assertCount(2, $all);
            $this->assertSame(0, (int) $all->sum('amount'), 'the two legs sum to zero');
        }
    }
}
