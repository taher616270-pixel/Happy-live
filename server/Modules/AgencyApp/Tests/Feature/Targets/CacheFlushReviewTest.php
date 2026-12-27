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
 * voice-room/meow-live-backend#210, third review (reviewer's proof, brought
 * into the suite).
 *
 * The month-close marks, the "tracked since" month, the retry list and the
 * give-up list lived in Cache::forever, and panel actions flush the cache
 * whole (cache:clear from the gift screens, Cache::flush from the grid
 * sorter). A flush between a timed-out month close and the next sweep
 * re-anchored tracking past September, which was then never closed. They
 * live in target_earning_month_closes / target_earning_unsettled_hosts now.
 */
class CacheFlushReviewTest extends AgencyRegressionTestCase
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

    private function snap(User $h): array
    {
        return [
            'rows' => DB::table('user_target_earnings')->where('user_id', $h->id)->orderBy('id')->get(['id', 'user_agency_id', 'period_start', 'earning_usd', 'agency_earning_usd', 'achieved_diamond'])->toArray(),
            'wallet_logs' => DB::table('wallet_logs')->where('user_id', $h->id)->count(),
            'targets' => DB::table('user_target')->where('user_id', $h->id)->get(['agency_id', 'period_start', 'user_diamonds'])->toArray(),
        ];
    }

    /** (1a) A generic cache:clear between a timed-out close and the next sweep. */
    public function test_flush_after_timed_out_close_loses_the_month(): void
    {
        $h = $this->host();
        Carbon::setTestNow(Carbon::parse('2026-09-20 12:00:00', 'UTC'));
        Artisan::call('users:update-salaries');
        Carbon::setTestNow(Carbon::parse('2026-09-30 23:55:00', 'UTC'));
        $this->gift($h, '2026-09-30 23:55:00');

        Carbon::setTestNow(Carbon::parse('2026-10-01 00:00:01', 'UTC'));
        $killed = Cache::lock(UpdateUserSalaries::LOCK, 1800);
        $killed->get();
        Sleep::fake(true, true);
        Artisan::call('users:reset-monthly-diamond');
        Sleep::fake(false);
        $killed->forceRelease();

        Artisan::call('cache:clear');           // what GiftController/GiftCategoryController/OctaneGridSortable do
        Cache::put('host_agency', true);

        Carbon::setTestNow(Carbon::parse('2026-10-01 00:40:00', 'UTC'));
        Artisan::call('users:update-salaries');
        Carbon::setTestNow(Carbon::parse('2026-10-01 00:50:00', 'UTC'));
        Artisan::call('users:update-salaries');
        $this->assertSeptemberSettled($h, 'September lost after a cache flush');
    }

    /** (1b) Re-close of an already-closed, paid month after a flush. */
    public function test_reclose_after_flush_is_idempotent(): void
    {
        $h = $this->host();
        Carbon::setTestNow(Carbon::parse('2026-09-30 23:55:00', 'UTC'));
        $this->gift($h, '2026-09-30 23:55:00');
        Carbon::setTestNow(Carbon::parse('2026-10-01 00:00:01', 'UTC'));
        Artisan::call('users:reset-monthly-diamond');
        $before = $this->snap($h);

        Artisan::call('cache:clear');
        Cache::put('host_agency', true);
        Carbon::setTestNow(Carbon::parse('2026-10-01 09:00:00', 'UTC'));
        Artisan::call('users:reset-monthly-diamond');
        $after = $this->snap($h);
        $this->assertEquals($before, $after);
    }

    /** (2) Host transferred A -> B after earning September in A; the close runs after the transfer. */
    public function test_close_after_transfer(): void
    {
        $h = $this->host();
        Carbon::setTestNow(Carbon::parse('2026-09-20 12:00:00', 'UTC'));
        $this->gift($h, '2026-09-20 12:00:00');
        Artisan::call('users:update-salaries');       // Sep row under A, paid
        $before = $this->snap($h);

        $b = $this->insertAgency(['bd_id' => 0, 'status' => 1]);
        DB::table('users')->where('id', $h->id)->update(['agency_id' => $b]);
        DB::table('users_joined_agencies')->insert(['agency_id' => $b, 'user_id' => $h->id, 'type' => 1,
            'join_date' => '2026-09-30', 'created_at' => '2026-09-30', 'updated_at' => '2026-09-30']);

        Carbon::setTestNow(Carbon::parse('2026-10-01 00:00:01', 'UTC'));
        Artisan::call('users:reset-monthly-diamond');
        $after = $this->snap($h);
        // September was earned and paid in A. The close, run after the move to
        // B, prices the host against the agency he is in now (B, 0 September
        // diamonds): it must not take back what A paid, nor pay anything new.
        $paidInA = $before['rows'][0];
        $this->assertSame((float) $paidInA->earning_usd, (float) collect($after['rows'])->firstWhere('id', $paidInA->id)->earning_usd, 'The paid September row in A is untouched.');
        $this->assertSame(0.0, (float) collect($after['rows'])->where('user_agency_id', $b)->sum('earning_usd'), 'Nothing new is paid under B for September.');
    }

    /** (4) The retry list and the give-up record survive a cache:clear. */
    public function test_register_survives_flush(): void
    {
        $h = $this->host();
        DB::table('monthly_diamond_receives')->insert([
            'user_id' => $h->id, 'agency_id' => $h->agency_id, 'monthly_diamond_received' => -1,
            'month' => '9', 'year' => '2026', 'old_diamond' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        // The September close loses him (MySQL 1264: negative counter).
        Carbon::setTestNow(Carbon::parse('2026-10-01 00:00:01', 'UTC'));
        Artisan::call('users:reset-monthly-diamond');
        $this->assertCount(1, TargetEarningCloseLedger::open(), 'Sanity: the close recorded the host it lost.');

        Artisan::call('cache:clear');
        Cache::put('host_agency', true);

        $this->assertCount(1, TargetEarningCloseLedger::open(), 'The retry list was wiped by a cache flush.');
        $this->assertTrue(TargetEarningCloseLedger::isMonthClosed(9, 2026), 'The month-closed mark was wiped by a cache flush.');

        for ($tick = 1; $tick <= UpdateUserSalaries::MAX_UNSETTLED_ATTEMPTS; $tick++) {
            Carbon::setTestNow(Carbon::parse('2026-10-01 00:00:00', 'UTC')->addMinutes(10 * $tick));
            Artisan::call('users:update-salaries');
        }
        $this->assertCount(1, TargetEarningCloseLedger::gaveUp(), 'Sanity: given up on.');

        Artisan::call('cache:clear');

        $this->assertSame([$h->id], TargetEarningCloseLedger::gaveUp()->pluck('user_id')->map(fn ($id) => (int) $id)->all(), 'The give-up record was wiped by a cache flush.');
        Artisan::call('salary:unsettled');
        $this->assertStringContainsString('salary:settle-host ' . $h->id . ' --window-start=2026-09-01 --period=monthly', Artisan::output());
    }

    /**
     * Review point 4: the host given up on is settled by hand once the cause
     * is fixed - same engine, the record marked settled, off the morning report.
     */
    public function test_settle_host_settles_a_given_up_host_and_clears_the_record(): void
    {
        $h = $this->host();
        Carbon::setTestNow(Carbon::parse('2026-09-30 23:55:00', 'UTC'));
        $this->gift($h, '2026-09-30 23:55:00');
        // A correction that overshot drives his September counter negative.
        $counter = DB::table('monthly_diamond_receives')->where(['user_id' => $h->id, 'month' => 9, 'year' => 2026]);
        (clone $counter)->update(['monthly_diamond_received' => -1]);

        Carbon::setTestNow(Carbon::parse('2026-10-01 00:00:01', 'UTC'));
        Artisan::call('users:reset-monthly-diamond');
        for ($tick = 1; $tick <= UpdateUserSalaries::MAX_UNSETTLED_ATTEMPTS; $tick++) {
            Carbon::setTestNow(Carbon::parse('2026-10-01 00:00:00', 'UTC')->addMinutes(10 * $tick));
            Artisan::call('users:update-salaries');
        }
        $this->assertCount(1, TargetEarningCloseLedger::gaveUp(), 'Sanity: given up on.');
        $this->assertNull($this->sep($h));

        // The cause is fixed (the bad correction is reversed), then by hand:
        (clone $counter)->update(['monthly_diamond_received' => self::TIER]);
        Carbon::setTestNow(Carbon::parse('2026-10-02 09:00:00', 'UTC'));

        $this->assertSame(2, Artisan::call('salary:settle-host', ['user_id' => $h->id, '--window-start' => '2026-10-01', '--period' => 'monthly']), 'An open window is refused.');
        $this->assertSame(2, Artisan::call('salary:settle-host', ['user_id' => $h->id, '--window-start' => '2026-09-02', '--period' => 'monthly']), 'A day that does not start a window is refused.');

        $exit = Artisan::call('salary:settle-host', ['user_id' => $h->id, '--window-start' => '2026-09-01', '--period' => 'monthly']);

        $this->assertSame(0, $exit, Artisan::output());
        $this->assertSeptemberSettled($h, 'salary:settle-host did not settle the host.');
        $this->assertTrue(TargetEarningCloseLedger::gaveUp()->isEmpty(), 'The record is cleared off the morning report.');
        $this->assertNotNull(DB::table('target_earning_unsettled_hosts')->where('user_id', $h->id)->value('settled_at'));

        Artisan::call('salary:unsettled');
        $this->assertStringContainsString('No unsettled hosts.', Artisan::output());
    }
}
