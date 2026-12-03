<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Six REAL processes (proc_open), released together by a barrier file, each cut 30 dollars off a user's wallet row that holds 100 (`DollarPots::cut`, in its own
 * transaction): exactly three of them cut, the other three are refused, and the row ends at 90 cut and never above its balance. Committed rows (the processes
 * are other connections): the test removes its own wallet row.
 */
class DollarPotsCutRaceTest extends TestCase
{
    private const WORKER = 'Modules/Wallet/Tests/Support/dollar_pot_cut_race_worker.php';

    private const PROCESSES = 6;

    private int $userId;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs real row locks (MySQL/MariaDB).');
        }
        $this->userId = DB::table('users')->insertGetId(['name' => 'pot-cut-race', 'uid' => 'PCR' . random_int(1000000, 9999999), 'type_user' => 0, 'created_at' => now(), 'updated_at' => now()]);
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
            $cmd = [PHP_BINARY, base_path(self::WORKER), (string) $this->userId, '30'];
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

    public function test_six_processes_cut_thirty_each_off_a_hundred_three_are_refused_and_the_row_never_passes_its_balance(): void
    {
        for ($round = 0; $round < 3; $round++) {
            DB::table('users_wallets')->where('user_id', $this->userId)->update(['balance' => 100, 'cut_amount' => 0]);

            $answers = $this->run8('r' . $round);

            $done = array_filter($answers, fn (string $a) => $a === 'DONE');
            $refused = array_filter($answers, fn (string $a) => str_starts_with($a, 'EXC RuntimeException'));
            $this->assertCount(3, $done, "round $round: " . json_encode($answers));
            $this->assertCount(3, $refused, "round $round: the others are refused, not deadlocked: " . json_encode($answers));
            $this->assertEquals(90, (float) DB::table('users_wallets')->where('user_id', $this->userId)->value('cut_amount'), "round $round");
        }
    }
}
