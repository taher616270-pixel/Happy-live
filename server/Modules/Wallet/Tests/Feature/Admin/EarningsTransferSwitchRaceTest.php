<?php

namespace Modules\Wallet\Tests\Feature\Admin;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Two admins press the profile switch at the same moment: the stored value must be turned over twice (back where it started). The old
 * code flipped the value it had loaded, so one of the two presses was lost. Two real PHP processes per user, released together; the
 * users are committed (a second process must see them) and removed at the end.
 */
class EarningsTransferSwitchRaceTest extends TestCase
{
    use \Tests\Concerns\LeavesTheDatabaseAsItFoundIt;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rememberTheDatabase();
    }

    public function test_two_simultaneous_presses_turn_the_switch_over_twice(): void
    {
        $ids = [];
        for ($i = 0; $i < 6; $i++) {
            $ids[] = (int) DB::table('users')->insertGetId([
                'name' => 'QA-fady-race', 'uid' => (string) random_int(10000000, 99999999), 'phone' => '+19990002' . random_int(100, 999),
                'email' => 'race' . uniqid() . '@example.test', 'earnings_transfer_enabled' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $go = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'qa-fady-go-' . uniqid();
        $procs = [];
        foreach ($ids as $id) {
            for ($k = 0; $k < 2; $k++) {
                $procs[] = [proc_open(
                    [PHP_BINARY, base_path('Modules/Wallet/Tests/Support/Scripts/earnings_transfer_toggle_worker.php'), (string) $id, $go],
                    [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                    $pipes,
                    base_path(),
                    array_merge(getenv(), ['APP_ENV' => 'testing'])
                ), $pipes];
            }
        }
        // every worker is booted and waiting; they are released by one file
        $deadline = microtime(true) + 150;
        while (count(glob($go . '.*') ?: []) < count($procs) && microtime(true) < $deadline) {
            usleep(20000);
        }
        $this->assertCount(count($procs), glob($go . '.*') ?: [], 'every worker booted');
        file_put_contents($go, 'go');
        foreach ($procs as [$process, $pipes]) {
            $this->assertIsResource($process);
            $out = stream_get_contents($pipes[1]);
            $err = stream_get_contents($pipes[2]);
            $this->assertSame('ok', trim($out), 'the worker ran its press: ' . substr($err, 0, 300));
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);
        }

        array_map('unlink', glob($go . '*') ?: []);
        $ended = DB::table('users')->whereIn('id', $ids)->pluck('earnings_transfer_enabled', 'id')->map(fn ($v) => (int) $v)->all();
        DB::table('users')->whereIn('id', $ids)->delete();

        $this->assertSame(array_fill_keys($ids, 0), $ended, 'two presses turn the value over twice: no press is lost');
    }
}
