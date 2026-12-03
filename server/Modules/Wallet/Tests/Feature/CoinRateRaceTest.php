<?php

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Support\CoinRate;
use Tests\TestCase;

/**
 * Six REAL processes change the coin price at the same instant (proc_open, one barrier). All six succeed, one after the other: none dies as a deadlock
 * victim, the history gets six rows whose `previous_rate` chain without a gap, and the price ends equal to the last row. The race runs on its own scratch copy of
 * the history table (the real one refuses DELETE, and the test base cannot put it back), dropped at the end; the locking and the retry are the same code.
 */
class CoinRateRaceTest extends TestCase
{
    private const WORKER = 'Modules/Wallet/Tests/Support/coin_rate_race_worker.php';

    private const PROCESSES = 6;

    private const SCRATCH = 'f_wallet__coin_rate_race';

    private int $before = 10000;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs real locks (MySQL/MariaDB).');
        }
        DB::statement('DROP TABLE IF EXISTS ' . self::SCRATCH);
        DB::statement('CREATE TABLE ' . self::SCRATCH . ' LIKE ' . CoinRate::TABLE);
        DB::table(self::SCRATCH)->insert(['rate' => $this->before, 'previous_rate' => null, 'changed_by' => null]);
    }

    protected function tearDown(): void
    {
        DB::statement('DROP TABLE IF EXISTS ' . self::SCRATCH);
        Cache::flush();
        parent::tearDown();
    }

    public function test_six_changes_at_once_all_succeed_in_order_and_the_history_chains(): void
    {
        $startId = (int) DB::table(self::SCRATCH)->max('id');
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'wlr6-' . uniqid();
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
        $targets = [];
        for ($i = 0; $i < self::PROCESSES; $i++) {
            $target = 20001 + $i;
            $targets[] = $target;
            $out = $dir . DIRECTORY_SEPARATOR . "out{$i}.txt";
            $ready = $dir . DIRECTORY_SEPARATOR . "ready{$i}";
            $procs[$i] = [
                'proc' => proc_open([PHP_BINARY, base_path(self::WORKER), (string) $target, self::SCRATCH], [0 => ['pipe', 'r'], 1 => ['file', $out, 'w'], 2 => ['file', $dir . DIRECTORY_SEPARATOR . "err{$i}.txt", 'w']], $pipes, base_path(), array_merge($env, ['TWO_PROCESS_RACE_READY' => $ready])),
                'out' => $out, 'ready' => $ready, 'pipes' => $pipes,
            ];
        }
        $deadline = microtime(true) + 90;
        while (microtime(true) < $deadline && count(array_filter($procs, fn ($p) => file_exists($p['ready']))) < self::PROCESSES) {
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

        foreach ($answers as $answer) {
            $this->assertArrayHasKey('to', $answer, 'a change died: ' . json_encode($answers));
        }
        $rows = DB::table(self::SCRATCH)->where('id', '>', $startId)->orderBy('id')->get();
        $this->assertCount(self::PROCESSES, $rows, json_encode($answers));
        $previous = $this->before;
        foreach ($rows as $row) {
            $this->assertSame($previous, (int) $row->previous_rate, 'the history must chain without a gap');
            $previous = (int) $row->rate;
        }
        $this->assertEqualsCanonicalizing($targets, $rows->pluck('rate')->map(fn ($r) => (int) $r)->all());
        $this->assertSame($previous, (int) DB::table(self::SCRATCH)->orderByDesc('id')->value('rate'));
    }
}
