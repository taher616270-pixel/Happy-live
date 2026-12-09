<?php

namespace Modules\AgencyApp\Tests\Feature\Targets;

use Modules\AgencyApp\Console\UpdateUserSalaries;
use Modules\AgencyApp\Entities\TargetGeneration;
use App\Models\User;
use Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod;
use Modules\AgencyApp\Services\Earnings\TargetEarningCloseLedger;
use Modules\AgencyApp\Support\TargetPeriod;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

/**
 * voice-room/meow-live-backend#210, adversarial review HIGH-1 / MEDIUM-1
 * (reviewer's proof, brought into the suite).
 *
 * At 00:00 on the 1st users:reset-monthly-diamond and users:update-salaries
 * both fire and share the salary engine lock. When the sweep won it, it priced
 * the NEW month and cleared every dirty bit; the month close then walked only
 * dirty hosts, found none, and reported success with September never settled.
 * And a month close that timed out on the lock was never run again.
 */
class MonthCloseAfterSweepTest extends AgencyRegressionTestCase
{
    private const TIER = 500000;

    private int $agencyId;

    protected function setUp(): void
    {
        parent::setUp();
        User::query()->where('target_earning_needs_update', 1)->update(['target_earning_needs_update' => 0]);
        foreach ([
            'timezone' => 'UTC', 'diamonds' => '100', 'hours' => '0', 'days' => '0',
            'agency_target_diamonds_per_usd' => '1000', 'all_target_or_nothing' => 'false',
            AgencyTargetPeriod::SETTING_KEY => TargetPeriod::MONTHLY,
        ] as $k => $v) {
            DB::table('settings')->updateOrInsert(['key' => $k], ['value' => $v, 'created_at' => now(), 'updated_at' => now()]);
            \App\Helpers\Common::forgetSettingCaches($k);
        }
        Cache::put('host_agency', true);
        // Deployed in September 2026: month closes are tracked from there.
        DB::table('target_earning_month_closes')->delete();
        DB::table('target_earning_month_closes')->insert(['year' => 2026, 'month' => 9, 'status' => 'tracking_start', 'created_at' => now(), 'updated_at' => now()]);
        $this->agencyId = $this->insertAgency(['bd_id' => 0, 'status' => 1]);
        TargetGeneration::startNew([[
            'diamonds' => self::TIER, 'usd' => 20, 'agency_share' => 10, 'db_percentage' => 3,
            'hours' => 0, 'days' => 0, 'moment' => '0,0,0', 'reel' => '0,0,0',
        ]], Carbon::create(2020, 1, 1));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Cache::flush();
        parent::tearDown();
    }

    private function host(): User
    {
        $h = $this->makeUser(['agency_id' => $this->agencyId, 'type_user' => 1, 'monthly_days' => 0, 'target_earning_needs_update' => 0]);
        DB::table('users_joined_agencies')->insert([
            'agency_id' => $this->agencyId, 'user_id' => $h->id, 'type' => 1,
            'join_date' => '2025-01-01', 'created_at' => '2025-01-01', 'updated_at' => '2025-01-01',
        ]);

        return $h->fresh();
    }

    private function gift(User $h, string $at): void
    {
        DB::table('gift_logs')->insert([
            'giftId' => 1, 'giftName' => 'QA', 'roomowner_id' => $h->id, 'giftNum' => 1, 'giftPrice' => self::TIER,
            'sender_id' => $h->id, 'receiver_id' => $h->id, 'agency_id' => $h->agency_id,
            'created_at' => $at, 'updated_at' => $at,
        ]);
        DB::table('monthly_diamond_receives')->insert([
            'user_id' => $h->id, 'agency_id' => $h->agency_id, 'monthly_diamond_received' => self::TIER,
            'month' => '9', 'year' => '2026', 'old_diamond' => 0, 'created_at' => $at, 'updated_at' => $at,
        ]);
        DB::table('users')->where('id', $h->id)->update(['target_earning_needs_update' => 1]);
    }

    private function sep(User $h): ?object
    {
        return DB::table('user_target_earnings')->where('user_id', $h->id)->where('period_start', '2026-09-01')->first();
    }

    private function assertSeptemberSettled(User $h, string $message): void
    {
        $row = $this->sep($h);
        $this->assertNotNull($row, $message);
        $this->assertSame((float) self::TIER, (float) $row->achieved_diamond);
        $this->assertGreaterThan(0.0, (float) $row->earning_usd, 'The host crossed the tier in September and is paid for it.');
    }

    /** The 00:00 sweep wins the engine lock on the 1st; the month close runs after it. */
    public function test_sweep_first_then_month_close(): void
    {
        $h = $this->host();
        Carbon::setTestNow(Carbon::parse('2026-09-30 23:55:00', 'UTC'));
        $this->gift($h, '2026-09-30 23:55:00');

        Carbon::setTestNow(Carbon::parse('2026-10-01 00:00:01', 'UTC'));
        Artisan::call('users:update-salaries');
        $closeExit = Artisan::call('users:reset-monthly-diamond');

        $this->assertSeptemberSettled($h, 'September was never settled for a host who crossed the tier at 23:55 on the 30th.');
        $this->assertSame(0, $closeExit);
    }

    /** Control: month close wins the lock. */
    public function test_month_close_first(): void
    {
        $h = $this->host();
        Carbon::setTestNow(Carbon::parse('2026-09-30 23:55:00', 'UTC'));
        $this->gift($h, '2026-09-30 23:55:00');

        Carbon::setTestNow(Carbon::parse('2026-10-01 00:00:01', 'UTC'));
        Artisan::call('users:reset-monthly-diamond');

        $this->assertSeptemberSettled($h, 'The month close settles the closed month.');
    }

    /**
     * MEDIUM-1: the month close waits for the engine, a killed sweep still
     * holds it, the close times out and fails. The month must still be closed
     * - by the first sweep that gets the engine - not lost.
     */
    public function test_a_month_close_that_timed_out_is_closed_by_the_next_sweep(): void
    {
        $h = $this->host();

        // The code has been running since September: the sweep tracks closes.
        Carbon::setTestNow(Carbon::parse('2026-09-20 12:00:00', 'UTC'));
        Artisan::call('users:update-salaries');

        Carbon::setTestNow(Carbon::parse('2026-09-30 23:55:00', 'UTC'));
        $this->gift($h, '2026-09-30 23:55:00');

        Carbon::setTestNow(Carbon::parse('2026-10-01 00:00:01', 'UTC'));
        $killedSweep = Cache::lock(UpdateUserSalaries::LOCK, 1800);
        $this->assertTrue($killedSweep->get());

        Sleep::fake(true, true);
        $closeExit = Artisan::call('users:reset-monthly-diamond');
        Sleep::fake(false);

        $this->assertSame(1, $closeExit, 'Sanity: the month close timed out on the engine lock.');
        $this->assertNull($this->sep($h), 'Sanity: nothing was settled by the close that timed out.');

        // The dead sweep's lock expires; the next scheduled sweep runs.
        $killedSweep->forceRelease();
        Carbon::setTestNow(Carbon::parse('2026-10-01 00:40:00', 'UTC'));
        Artisan::call('users:update-salaries');

        $this->assertSeptemberSettled($h, 'A month close that timed out was never run again - September lost for good.');

        // And the scheduled close, if it ever comes round again, has nothing left to do.
        $this->assertTrue(TargetEarningCloseLedger::isMonthClosed(9, 2026));
    }
}
