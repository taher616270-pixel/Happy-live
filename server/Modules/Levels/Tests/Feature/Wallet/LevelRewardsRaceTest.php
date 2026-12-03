<?php

namespace Modules\Levels\Tests\Feature\Wallet;

use Illuminate\Support\Facades\DB;
use Modules\Levels\Jobs\RewardWinnerLevel;
use Modules\Levels\Jobs\RewardWinnerLevelInterval;
use Tests\TestCase;

/**
 * #1278, the real thing: two WORKERS (two processes, a shared lock) handle the same level-up of the same user at the same moment. Each
 * one's granter takes 1.5 s, so without the lock both pass the "not taken yet" check and both give everything. The rows are committed
 * (no transaction can span two processes), so the test builds its own data and removes it in tearDown.
 */
class LevelRewardsRaceTest extends TestCase
{
    private int $userId = 0;
    private int $intervalId = 0;
    private string $dir = '';

    use \Modules\Levels\Tests\Support\RequiresFeatures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Wallet');
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        $this->dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'k1race_' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        if ($this->userId) {
            DB::table('winner_level_intervals')->where('user_id', $this->userId)->delete();
            DB::table('user_coin_logs')->where('user_id', $this->userId)->delete();
            DB::table('users')->where('id', $this->userId)->delete();
        }
        if ($this->intervalId) {
            DB::table('reward_level_intervals')->where('level_interval_id', $this->intervalId)->delete();
            DB::table('level_intervals')->where('id', $this->intervalId)->delete();
        }
        foreach (glob($this->dir . DIRECTORY_SEPARATOR . '*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function fixtures(int $type): void
    {
        $this->userId = DB::table('users')->insertGetId(['name' => 'race1278', 'uid' => 'R1278' . random_int(100000, 999999), 'coin_balance' => 1000, 'created_at' => now(), 'updated_at' => now()]);
        $this->intervalId = DB::table('level_intervals')->insertGetId(['name' => 'race', 'min' => 1, 'max' => 100, 'type' => $type, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([['coins', 25], ['vip', 501], ['ware', 502]] as [$kind, $target]) {
            DB::table('reward_level_intervals')->insert(['level_interval_id' => $this->intervalId, 'type' => $kind, 'target' => $target, 'expire' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** @return list<array{string, string}> output and exit code of each worker */
    private function twoWorkers(string $job, int $type): array
    {
        $script = base_path('Modules/Levels/Tests/Support/level_reward_worker.php');
        $log = $this->dir . DIRECTORY_SEPARATOR . 'grants.log';
        $env = array_merge($_SERVER, [
            'APP_ENV' => 'testing',
            'DB_DATABASE' => (string) DB::connection()->getDatabaseName(),
            'CACHE_DRIVER' => 'file',
            'CACHE_STORE' => 'file',
        ]);
        $env = array_filter($env, 'is_string');

        $procs = [];
        for ($i = 0; $i < 2; $i++) {
            $cmd = '"' . PHP_BINARY . '" ' . escapeshellarg($script) . ' ' . implode(' ', array_map('escapeshellarg', [$job, (string) $this->userId, '5', (string) $type, $this->dir, $log, '1500']));
            $procs[$i] = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i], base_path(), $env);
        }

        $results = [];
        foreach ($procs as $i => $proc) {
            $out = stream_get_contents($pipes[$i][1]) . stream_get_contents($pipes[$i][2]);
            fclose($pipes[$i][1]);
            fclose($pipes[$i][2]);
            $results[] = [trim($out), (string) proc_close($proc)];
        }

        return $results;
    }

    private function grantLines(): array
    {
        $log = $this->dir . DIRECTORY_SEPARATOR . 'grants.log';

        return is_file($log) ? array_values(array_filter(explode("\n", (string) file_get_contents($log)))) : [];
    }

    public function test_two_workers_on_the_same_level_up_give_everything_once(): void
    {
        $this->fixtures(9501);

        $results = $this->twoWorkers(RewardWinnerLevel::class, 9501);

        $lines = $this->grantLines();
        $this->assertCount(2, $lines, 'vip + ware once, not once per worker: ' . json_encode([$lines, $results]));
        $this->assertSame(1025.0, (float) DB::table('users')->where('id', $this->userId)->value('coin_balance'), 'the 25 coins were given twice: ' . json_encode($results));
        $this->assertSame(3, DB::table('winner_level_intervals')->where('user_id', $this->userId)->count());
    }

    public function test_two_workers_on_the_same_sender_interval_give_everything_once(): void
    {
        $this->fixtures(9502);

        $results = $this->twoWorkers(RewardWinnerLevelInterval::class, 9502);

        $this->assertCount(2, $this->grantLines(), json_encode($results));
        $this->assertSame(1025.0, (float) DB::table('users')->where('id', $this->userId)->value('coin_balance'));
        $this->assertSame(3, DB::table('winner_level_intervals')->where('user_id', $this->userId)->count());
    }
}
