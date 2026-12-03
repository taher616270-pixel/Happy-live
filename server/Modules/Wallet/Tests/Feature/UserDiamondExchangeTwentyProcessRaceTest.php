<?php

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Support\ConvertRates;
use Tests\TestCase;

/**
 * Twenty REAL processes (proc_open), released together by a barrier file, each converting the WHOLE diamond balance of one user under its own key:
 * exactly one converts, the other nineteen are refused, the balance never goes below zero and the coins land once. Committed rows (no transaction
 * wrapper); the diamond ledger and the user are removed at the end.
 */
class UserDiamondExchangeTwentyProcessRaceTest extends TestCase
{
    private const WORKER = 'Modules/Wallet/Tests/Support/user_diamond_race_worker.php';

    private const PROCESSES = 20;

    private ?int $userId = null;

    private ?string $oldPercent = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs real row locks (MySQL/MariaDB).');
        }
        $this->oldPercent = DB::table('settings')->where('key', ConvertRates::key(ConvertRates::DIAMOND))->value('value');
        DB::table('settings')->where('key', ConvertRates::key(ConvertRates::DIAMOND))->delete();
        DB::table('settings')->insert(['key' => ConvertRates::key(ConvertRates::DIAMOND), 'value' => '2000', 'created_at' => now(), 'updated_at' => now()]);
        Cache::flush();
        $this->userId = DB::table('users')->insertGetId([
            'name' => 'race20', 'uid' => 'R20' . random_int(1000000, 9999999), 'coin_balance' => 0, 'exchange_diamonds' => 100,
            'type_user' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        if ($this->userId) {
            DB::table('f_wallet__diamond_logs')->where('user_id', $this->userId)->delete();
            DB::table('user_coin_logs')->where('user_id', $this->userId)->delete();
            DB::table('users')->where('id', $this->userId)->delete();
        }
        DB::table('settings')->where('key', ConvertRates::key(ConvertRates::DIAMOND))->delete();
        if ($this->oldPercent !== null) {
            DB::table('settings')->insert(['key' => ConvertRates::key(ConvertRates::DIAMOND), 'value' => $this->oldPercent, 'created_at' => now(), 'updated_at' => now()]);
        }
        Cache::flush();
        parent::tearDown();
    }

    /** @return list<array<string, mixed>> the answer of each process */
    private function run20(): array
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'wlt20-' . uniqid();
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
            $err = $dir . DIRECTORY_SEPARATOR . "err{$i}.txt";
            $ready = $dir . DIRECTORY_SEPARATOR . "ready{$i}";
            $cmd = [PHP_BINARY, base_path(self::WORKER), (string) $this->userId, '100', 'k20-' . uniqid() . "-{$i}"];
            $procs[$i] = ['proc' => proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', $out, 'w'], 2 => ['file', $err, 'w']], $pipes, base_path(), array_merge($env, ['TWO_PROCESS_RACE_READY' => $ready])), 'out' => $out, 'ready' => $ready, 'pipes' => $pipes];
        }
        // every process booted and waiting at the gate, then released at once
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
            $answers[] = json_decode(trim((string) @file_get_contents($p['out'])), true) ?? ['status' => 'RAW'];
        }
        foreach (glob($dir . DIRECTORY_SEPARATOR . '*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($dir);

        return $answers;
    }

    public function test_twenty_processes_for_the_whole_balance_convert_once_and_the_balance_never_goes_below_zero(): void
    {
        $answers = $this->run20();

        $statuses = array_count_values(array_map(fn (array $a) => (string) $a['status'], $answers));
        ksort($statuses);
        $this->assertSame(['insufficient' => self::PROCESSES - 1, 'ok' => 1], $statuses, json_encode($answers));
        $this->assertSame(0, (int) DB::table('users')->where('id', $this->userId)->value('exchange_diamonds'), 'the diamonds are taken once, never below zero');
        $this->assertSame(20, (int) DB::table('users')->where('id', $this->userId)->value('coin_balance'), 'the coins land once');
        $this->assertSame(1, DB::table('f_wallet__diamond_logs')->where('user_id', $this->userId)->count());
        $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $this->userId)->count());
    }
}
