<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod;
use Modules\AgencyApp\Support\TargetPeriod;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/**
 * Two schedulers close the same weekly target window in the same moment (the command runs every ten minutes, and a hand run can land on a tick): one
 * closing row, and the pass that calculates every host runs ONCE. Two REAL processes, committed rows. Nuo as it is: 11-21..11-27 and 11-28..11-28 closed, the
 * window that just ended on 12-06 is the Sunday week 11-29..12-05.
 */
class TargetWindowClosedByTwoProcessesIsClosedOnceTest extends TestCase
{
    private const WORKER = 'Modules/AgencyApp/Tests/Support/close_target_window_worker.php';

    private ?string $before = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->before = DB::table('settings')->where('key', AgencyTargetPeriod::SETTING_KEY)->value('value');
        DB::table('settings')->where('key', AgencyTargetPeriod::SETTING_KEY)->delete();
        DB::table('settings')->insert(['key' => AgencyTargetPeriod::SETTING_KEY, 'value' => TargetPeriod::WEEKLY, 'created_at' => now(), 'updated_at' => now()]);
        $this->clean();
        foreach ([['2026-11-21', '2026-11-27'], ['2026-11-28', '2026-11-28']] as [$start, $end]) {
            DB::table('target_earning_window_closes')->insert([
                'period_type' => TargetPeriod::WEEKLY, 'window_start' => $start, 'window_end' => $end, 'status' => 'closed', 'runs' => 1,
                'started_at' => now(), 'closed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    protected function tearDown(): void
    {
        $this->clean();
        DB::table('settings')->where('key', AgencyTargetPeriod::SETTING_KEY)->delete();
        if ($this->before !== null) {
            DB::table('settings')->insert(['key' => AgencyTargetPeriod::SETTING_KEY, 'value' => $this->before, 'created_at' => now(), 'updated_at' => now()]);
        }
        parent::tearDown();
    }

    private function clean(): void
    {
        DB::table('target_earning_window_closes')->where('period_type', TargetPeriod::WEEKLY)->whereIn('window_start', ['2026-11-21', '2026-11-28', '2026-11-29'])->delete();
    }

    public function test_two_processes_closing_the_same_window_make_one_closing_row_and_one_pass(): void
    {
        $r = TwoProcessRace::run(base_path(self::WORKER), ['2026-12-06 10:00:00'], ['2026-12-06 10:00:00'], rounds: 1, options: ['ready' => true, 'timeout' => 180, 'env' => ['CACHE_STORE' => 'file', 'CACHE_DRIVER' => 'file']])[0];   // the pass takes a cache lock: two processes share it only on a shared store (the test environment's default is per process)
        foreach (['a', 'b'] as $side) {
            $this->assertFalse($r[$side]['timed_out'], $r[$side]['stderr']);
            $this->assertStringStartsWith('ok', trim($r[$side]['out']), "worker {$side}: " . $r[$side]['out']);
        }

        $rows = DB::table('target_earning_window_closes')->where('period_type', TargetPeriod::WEEKLY)->whereIn('window_start', ['2026-11-21', '2026-11-28', '2026-11-29'])->orderBy('window_start')->get();
        $this->assertSame(['2026-11-21', '2026-11-28', '2026-11-29'], $rows->map(fn ($x) => substr((string) $x->window_start, 0, 10))->all(), 'one row for the window that just ended, and none for 11-22');
        $this->assertSame('closed', $rows[2]->status);
        $this->assertSame('2026-12-05', substr((string) $rows[2]->window_end, 0, 10));
        $this->assertSame(1, (int) $rows[2]->runs, 'the pass that calculates every host ran once: the second process found the window closed');
        $this->assertSame([1, 1], [(int) $rows[0]->runs, (int) $rows[1]->runs], 'the windows paid before are not touched');
    }
}
