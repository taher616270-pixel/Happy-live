<?php

namespace Modules\AgencyApp\Tests\Feature\Console;

use App\Support\WatchChecks;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * R1 (wave 6): the morning report of appgo:watch-disk names the hosts the salary retry gave up on through the WatchChecks
 * slot. With the agencies feature (it registers the 'salary_sweep' check) it lists them; on a base without the feature (nothing
 * registered) it stays quiet about them.
 */
class WatchDiskUnsettledHostsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DB::table('target_earning_unsettled_hosts')->where('user_id', 987001)->delete();
    }

    protected function tearDown(): void
    {
        DB::table('target_earning_unsettled_hosts')->where('user_id', 987001)->delete();
        parent::tearDown();
    }

    private function watchOutput(): string
    {
        Artisan::call('appgo:watch-disk');

        return Artisan::output();
    }

    private function giveUp(int $userId): void
    {
        DB::table('target_earning_unsettled_hosts')->insert(['user_id' => $userId, 'period_type' => 'daily', 'window_start' => now()->toDateString(), 'window_end' => now()->toDateString(), 'month' => (int) now()->month, 'year' => (int) now()->year, 'gave_up_at' => now(), 'settled_at' => null, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_the_agencies_feature_makes_the_report_list_the_hosts_that_were_never_settled(): void
    {
        $this->giveUp(987001);

        $this->assertStringContainsString('user_ids: 987001', $this->watchOutput());
    }

    public function test_a_host_that_was_settled_after_all_is_not_listed(): void
    {
        $this->giveUp(987001);
        DB::table('target_earning_unsettled_hosts')->where('user_id', 987001)->update(['settled_at' => now()]);

        $this->assertStringNotContainsString('987001', $this->watchOutput());
    }

    public function test_a_base_without_the_agencies_feature_has_nothing_to_say_about_unsettled_hosts(): void
    {
        $this->giveUp(987001);
        $was = WatchChecks::flush();
        $this->beforeApplicationDestroyed(fn () => WatchChecks::restore($was));

        $this->assertStringNotContainsString('987001', $this->watchOutput());
    }

    public function test_a_stale_salary_sweep_heartbeat_is_a_problem_and_a_fresh_one_is_not(): void
    {
        $key = \Modules\AgencyApp\Console\UpdateUserSalaries::HEARTBEAT_KEY;
        $lines = fn () => array_values(array_filter(WatchChecks::run(), fn ($r) => str_contains($r['line'], 'users:update-salaries')));

        \Illuminate\Support\Facades\Cache::put($key, now()->subMinutes(45)->toDateTimeString(), 600);
        $this->assertTrue($lines()[0]['problem'], 'forty-five minutes without a beat is three missed cycles');

        \Illuminate\Support\Facades\Cache::put($key, now()->subMinutes(3)->toDateTimeString(), 600);
        $this->assertFalse($lines()[0]['problem']);

        \Illuminate\Support\Facades\Cache::forget($key);
        $this->assertTrue($lines()[0]['problem'], 'no beat at all is a problem too');
    }
}
