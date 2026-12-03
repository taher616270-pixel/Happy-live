<?php

namespace Tests\Feature\Rewards;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The claim is the database's, so the proof is made with real processes: twenty payers, each its own application and its own connection,
 * released by one file lock, give the SAME named reward at the same instant. The kind they pay adds one to the user's counter column, so the
 * counter is the number of gifts that really happened. A sequential test cannot show this: the race is the failure.
 */
class RewardEngineConcurrencyTest extends TestCase
{
    private array $userIds = [];

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        if ($this->userIds) {
            DB::table('reward_grants')->whereIn('user_id', $this->userIds)->delete();
            DB::table('users')->whereIn('id', $this->userIds)->delete();
        }
        parent::tearDown();
    }

    private function user(): int
    {
        return $this->userIds[] = User::factory()->create(['android_version' => 0, 'notification_id' => null])->id;
    }

    /** @return list<array<string,mixed>> */
    private function payTogether(array $plans): array
    {
        $lockfile = tempnam(sys_get_temp_dir(), 'rwdlk');
        $exclusive = fopen($lockfile, 'r');
        flock($exclusive, LOCK_EX);

        $children = [];
        foreach ($plans as $plan) {
            $stderr = tempnam(sys_get_temp_dir(), 'rwdlke');
            $process = proc_open(
                [PHP_BINARY, base_path('tests/Feature/Rewards/fixtures/reward_give_worker.php'), DB::connection()->getDatabaseName(), $lockfile, json_encode($plan)],
                [1 => ['pipe', 'w'], 2 => ['file', $stderr, 'w']],
                $pipes,
                base_path(),
                array_merge(getenv(), ['APP_ENV' => 'testing'])
            );
            $this->assertIsResource($process, 'could not start a payer');
            $children[] = [$process, $pipes, $stderr];
        }
        foreach ($children as [, $pipes]) {
            fgets($pipes[1]); // READY: booted, waiting on the lock
        }
        flock($exclusive, LOCK_UN);
        fclose($exclusive);

        $results = [];
        foreach ($children as [$process, $pipes, $stderr]) {
            $line = trim((string) stream_get_contents($pipes[1]));
            fclose($pipes[1]);
            proc_close($process);
            $err = (string) @file_get_contents($stderr);
            @unlink($stderr);
            $decoded = json_decode($line, true);
            $this->assertIsArray($decoded, "a payer printed no result: {$line} {$err}");
            $results[] = $decoded;
        }
        @unlink($lockfile);

        return $results;
    }

    public function test_twenty_payers_of_the_same_named_reward_give_it_once(): void
    {
        $user = $this->user();
        $key = 'unit:race-' . bin2hex(random_bytes(4));

        $results = $this->payTogether(array_fill(0, 20, ['user' => $user, 'key' => $key]));

        $this->assertSame([], array_values(array_filter($results, fn (array $r) => isset($r['exception']))), 'no payer failed: ' . json_encode($results));
        $this->assertCount(1, array_filter($results, fn (array $r) => $r['granted'] === true), 'exactly one payer gave it: ' . json_encode($results));
        $this->assertSame(19, count(array_filter($results, fn (array $r) => $r['reason'] === 'duplicate')), 'every other payer was told it was already given');
        $this->assertSame(1, (int) DB::table('users')->where('id', $user)->value('android_version'), 'the reward reached the user once');
        $this->assertSame(1, DB::table('reward_grants')->where('ledger_key', $key . '|1')->count(), 'one row in the ledger');
    }

    public function test_payers_of_different_names_do_not_wait_for_each_other_and_all_give(): void
    {
        $user = $this->user();
        $plans = [];
        for ($i = 0; $i < 6; $i++) {
            $plans[] = ['user' => $user, 'key' => 'unit:many-' . bin2hex(random_bytes(3)) . $i];
        }

        $results = $this->payTogether($plans);

        $this->assertSame([], array_values(array_filter($results, fn (array $r) => isset($r['exception']))), json_encode($results));
        $this->assertSame(6, count(array_filter($results, fn (array $r) => $r['granted'] === true)));
        $this->assertSame(6, (int) DB::table('users')->where('id', $user)->value('android_version'));
    }
}
