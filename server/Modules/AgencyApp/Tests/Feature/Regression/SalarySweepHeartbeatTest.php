<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use Modules\AgencyApp\Console\UpdateUserSalaries;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * users:update-salaries used to be able to stop firing with nothing to say
 * so (#189) — appendOutputTo (Kernel.php) writes nothing if the process
 * never launches, and the per-host Log::error lines only fire while it is
 * still running. Before the 2026-09-20 money-safety audit, opening my-store
 * papered over exactly this by recalculating inline on every visit; that
 * inline call is now gone (ReadEndpointMustNotMoveMoneyTest), so a dead
 * scheduler has nothing left standing in for it. This pins the heartbeat
 * that replaces it: appgo:watch-disk must be able to tell a live sweep from a
 * dead one through the existing $problems/Log::error channel, not a new one.
 */
class SalarySweepHeartbeatTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['users', 'user_target_earnings'] as $table) {
            if (!Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in meow_qa_test.");
            }
        }
    }

    public function test_a_completed_round_writes_the_heartbeat(): void
    {
        $this->assertNull(Cache::get(UpdateUserSalaries::HEARTBEAT_KEY));

        Artisan::call('users:update-salaries');

        $this->assertNotNull(
            Cache::get(UpdateUserSalaries::HEARTBEAT_KEY),
            'A completed sweep must leave a heartbeat behind for appgo:watch-disk to read.'
        );
    }

    /**
     * --disk=100 / --errors=PHP_INT_MAX isolate the heartbeat check from the
     * machine's own disk usage and log history, which the heartbeat check
     * has nothing to do with.
     */
    private function watchDisk(): int
    {
        return Artisan::call('appgo:watch-disk', [
            '--quiet-ok' => true,
            '--disk'     => 100,
            '--errors'   => PHP_INT_MAX,
        ]);
    }

    public function test_watch_disk_reports_success_when_the_heartbeat_is_fresh(): void
    {
        Cache::forever(UpdateUserSalaries::HEARTBEAT_KEY, now()->toISOString());

        $exitCode = $this->watchDisk();

        $this->assertSame(0, $exitCode, Artisan::output());
    }

    public function test_watch_disk_flags_a_stale_heartbeat(): void
    {
        Cache::forever(UpdateUserSalaries::HEARTBEAT_KEY, now()->subMinutes(31)->toISOString());

        $exitCode = $this->watchDisk();

        $this->assertSame(
            1,
            $exitCode,
            'A 31-minute-old heartbeat (three missed ten-minute cycles) must fail the check.'
        );
    }

    public function test_watch_disk_flags_a_missing_heartbeat(): void
    {
        Cache::forget(UpdateUserSalaries::HEARTBEAT_KEY);

        $exitCode = $this->watchDisk();

        $this->assertSame(1, $exitCode, 'A sweep that has never once reported in must fail the check.');
    }
}
