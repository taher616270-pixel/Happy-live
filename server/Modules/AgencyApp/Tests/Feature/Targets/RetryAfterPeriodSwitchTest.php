<?php

namespace Modules\AgencyApp\Tests\Feature\Targets;

use Modules\AgencyApp\Console\UpdateUserSalaries;
use Modules\AgencyApp\Entities\TargetGeneration;
use App\Models\User;
use Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod;
use Modules\AgencyApp\Services\Earnings\TargetEarningCloseLedger;
use Modules\Targets\Services\Earnings\UnitTargetSystem;
use Modules\AgencyApp\Support\TargetPeriod;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

/**
 * voice-room/meow-live-backend#210, adversarial review MEDIUM-2 (reviewer's
 * proof, brought into the suite and driven through the real close pass).
 *
 * agencies:close-target-window loses a host for the fifteen_days window 09-01..09-15.
 * Before the retry runs, the owner switches the period to monthly. The retry
 * used to resolve the window from TODAY's period type: it wrote a monthly
 * 09-01..09-30 row, left the fifteen_days window unsettled, and drained the
 * register as if it had succeeded.
 */
class RetryAfterPeriodSwitchTest extends AgencyRegressionTestCase
{
    private const TIER = 500000;

    private ?\Illuminate\Database\Connection $otherWriter = null;

    protected function tearDown(): void
    {
        $this->releaseBdSalaries();
        Carbon::setTestNow();
        Cache::flush();
        parent::tearDown();
    }

    private function set(string $k, string $v): void
    {
        DB::table('settings')->updateOrInsert(['key' => $k], ['value' => $v, 'created_at' => now(), 'updated_at' => now()]);
        \App\Helpers\Common::forgetSettingCaches($k);
    }

    private function holdBdSalariesFromAnotherWriter(): void
    {
        config(['database.connections.mysql_other_writer' => config('database.connections.mysql')]);
        $this->otherWriter = DB::connection('mysql_other_writer');
        $this->otherWriter->beginTransaction();
        $this->otherWriter->select('SELECT id FROM bd_monthly_earnings WHERE month = 9 AND year = 2026 FOR UPDATE');
        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
    }

    private function releaseBdSalaries(): void
    {
        if ($this->otherWriter === null) {
            return;
        }
        $this->otherWriter->rollBack();
        DB::purge('mysql_other_writer');
        $this->otherWriter = null;
        DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
    }

    private function loseHostInTheFifteenDayClose(): User
    {
        User::query()->where('target_earning_needs_update', 1)->update(['target_earning_needs_update' => 0]);
        foreach (['timezone' => 'UTC', 'diamonds' => '100', 'hours' => '0', 'days' => '0',
            'agency_target_diamonds_per_usd' => '1000', 'all_target_or_nothing' => 'false',
            AgencyTargetPeriod::SETTING_KEY => TargetPeriod::FIFTEEN_DAYS] as $k => $v) {
            $this->set($k, $v);
        }
        Cache::put('host_agency', true);

        $bdId = DB::table('admin_users')->insertGetId([
            'email' => 'bd210r_' . uniqid(), 'password' => Hash::make('bd-210-review'),
            'name' => 'BD #210 review', 'type' => 'bd', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $agency = $this->insertAgency(['bd_id' => $bdId, 'status' => 1]);

        TargetGeneration::startNew([[
            'diamonds' => self::TIER, 'usd' => 20, 'agency_share' => 10, 'db_percentage' => 3,
            'hours' => 0, 'days' => 0, 'moment' => '0,0,0', 'reel' => '0,0,0',
        ]], Carbon::create(2020, 1, 1));

        $h = $this->makeUser(['agency_id' => $agency, 'type_user' => 1, 'monthly_days' => 0, 'target_earning_needs_update' => 0]);
        DB::table('users_joined_agencies')->insert(['agency_id' => $agency, 'user_id' => $h->id, 'type' => 1,
            'join_date' => '2025-01-01', 'created_at' => '2025-01-01', 'updated_at' => '2025-01-01']);
        DB::table('gift_logs')->insert([
            'giftId' => 1, 'giftName' => 'QA', 'roomowner_id' => $h->id, 'giftNum' => 1, 'giftPrice' => self::TIER,
            'sender_id' => $h->id, 'receiver_id' => $h->id, 'agency_id' => $agency,
            'created_at' => '2026-09-10 12:00:00', 'updated_at' => '2026-09-10 12:00:00',
        ]);

        // The close pass of 09-01..09-15 loses this host to a lock conflict.
        Carbon::setTestNow(Carbon::parse('2026-09-16 00:00:00', 'UTC'));
        $this->holdBdSalariesFromAnotherWriter();
        Artisan::call('agencies:close-target-window');
        $this->releaseBdSalaries();

        $this->assertSame(0, DB::table('user_target_earnings')->where('user_id', $h->id)->count(), 'Sanity: the close pass lost the host.');

        return $h;
    }

    private function assertTheFifteenDayWindowWasSettled(User $h): void
    {
        $rows = DB::table('user_target_earnings')->where('user_id', $h->id)->get(['period_type', 'period_start', 'period_end', 'achieved_diamond']);

        $settled = $rows->first(fn ($r) => $r->period_type === TargetPeriod::FIFTEEN_DAYS
            && $r->period_start === '2026-09-01'
            && str_starts_with((string) $r->period_end, '2026-09-15'));

        $this->assertNotNull(
            $settled,
            'The retry must settle the window that lost the host (fifteen_days 09-01..09-15); it wrote: ' . json_encode($rows)
        );
        $this->assertSame((float) self::TIER, (float) $settled->achieved_diamond);
        $this->assertFalse(
            $rows->contains(fn ($r) => $r->period_type === TargetPeriod::MONTHLY),
            'The retry priced a monthly window that nobody lost: ' . json_encode($rows)
        );
        $this->assertTrue(TargetEarningCloseLedger::open()->isEmpty(), 'Nothing left open.');
        $this->assertNotNull(
            DB::table('target_earning_unsettled_hosts')->where(['user_id' => $h->id, 'period_type' => TargetPeriod::FIFTEEN_DAYS, 'window_start' => '2026-09-01'])->value('settled_at'),
            'The record of the lost host is marked settled, for the window he was lost from.'
        );
    }

    public function test_register_entry_written_under_fifteen_days_is_retried_under_monthly(): void
    {
        $h = $this->loseHostInTheFifteenDayClose();

        // Owner switches the period to monthly before the retry runs.
        $this->set(AgencyTargetPeriod::SETTING_KEY, TargetPeriod::MONTHLY);

        Carbon::setTestNow(Carbon::parse('2026-09-16 00:10:00', 'UTC'));
        // --skip-backlog would not retry at all; only the scheduled sweep does.
        DB::table('users')->where('id', $h->id)->update(['target_earning_needs_update' => 0]);
        Artisan::call('users:update-salaries');

        $this->assertTheFifteenDayWindowWasSettled($h);
    }

    /**
     * While the unit system is on the retry waits; when the owner switches back
     * it resumes with the entry's own period type, not the one live by then.
     */
    public function test_a_retry_paused_by_the_unit_system_resumes_with_its_own_period(): void
    {
        $h = $this->loseHostInTheFifteenDayClose();
        DB::table('users')->where('id', $h->id)->update(['target_earning_needs_update' => 0]);

        $this->set(UnitTargetSystem::SETTING_KEY, 'unit');
        Carbon::setTestNow(Carbon::parse('2026-09-16 00:10:00', 'UTC'));
        Artisan::call('users:update-salaries');

        $this->assertSame(0, DB::table('user_target_earnings')->where('user_id', $h->id)->count(), 'Paused under the unit system.');
        $waiting = TargetEarningCloseLedger::open();
        $this->assertCount(1, $waiting, 'The entry waits.');
        $this->assertSame(0, (int) $waiting->first()->attempts, 'A paused retry spends no attempt.');

        $this->set(UnitTargetSystem::SETTING_KEY, 'tiered');
        $this->set(AgencyTargetPeriod::SETTING_KEY, TargetPeriod::MONTHLY);
        Carbon::setTestNow(Carbon::parse('2026-09-16 00:20:00', 'UTC'));
        Artisan::call('users:update-salaries');

        $this->assertTheFifteenDayWindowWasSettled($h);
    }
}
