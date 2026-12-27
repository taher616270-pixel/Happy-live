<?php

namespace Modules\AgencyApp\Tests\Feature\Targets;

use Modules\AgencyApp\Console\UpdateUserSalaries;
use Modules\AgencyApp\Entities\TargetGeneration;
use App\Models\User;
use Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod;
use Modules\AgencyApp\Support\TargetPeriod;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

/**
 * voice-room/meow-live-backend#210, fourth review (reviewer's proof, brought
 * into the suite), M1.
 *
 * A host lost in agency A, then moved to B, was "settled" by salary:settle-host
 * or the automatic retry against B: a $0 row under B, nothing under A, the
 * record marked settled - and A's $100 never paid. A closed tiered window
 * belongs to the agency it was earned in; the engine prices a host against the
 * agency he is in now, so both paths refuse such a host now, with the reason on
 * the record, and never mark it settled.
 */
class SettleHostReviewTest extends AgencyRegressionTestCase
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
        DB::table('target_earning_month_closes')->delete();
        DB::table('target_earning_month_closes')->insert(['year' => 2026, 'month' => 9, 'status' => 'closed', 'closed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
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
            'ledger' => DB::table('target_earning_unsettled_hosts')->where('user_id', $h->id)->get(['attempts', 'settled_at', 'gave_up_at'])->toArray(),
        ];
    }

    public function test_settle_host_after_transfer(): void
    {
        $h = $this->host();
        Carbon::setTestNow(Carbon::parse('2026-09-20 12:00:00', 'UTC'));
        $this->gift($h, '2026-09-20 12:00:00');
        DB::table('users')->where('id', $h->id)->update(['target_earning_needs_update' => 0]); // lost: never swept
        \Modules\AgencyApp\Services\Earnings\TargetEarningCloseLedger::recordUnsettled(9, 2026, null, TargetPeriod::MONTHLY, [$h->id => 'Deadlock found']);

        $b = $this->insertAgency(['bd_id' => 0, 'status' => 1]);
        DB::table('users')->where('id', $h->id)->update(['agency_id' => $b]);

        Carbon::setTestNow(Carbon::parse('2026-10-02 10:00:00', 'UTC'));
        $exit = Artisan::call('salary:settle-host', ['user_id' => $h->id, '--window-start' => '2026-09-01', '--period' => 'monthly']);
        $out = Artisan::output();
        $this->assertSame(1, $exit, 'salary:settle-host must refuse a host who moved agency: ' . $out);
        $this->assertStringContainsString("settle manually for agency {$this->agencyId}", $out);
        $this->assertSame(0, DB::table('user_target_earnings')->where('user_id', $h->id)->where('user_agency_id', $b)->count(), 'A $0 row was written under the new agency.');
        $record = DB::table('target_earning_unsettled_hosts')->where('user_id', $h->id)->first();
        $this->assertNull($record->settled_at, 'The record was marked settled although agency A was never paid.');
        $this->assertStringContainsString('moved agency', (string) $record->last_error);
        $this->assertSame($this->agencyId, (int) $record->agency_id, 'The agency the window was earned in is on the record.');
    }

    /** The automatic retry path: gives up with the reason, never marks settled. */
    public function test_retry_after_transfer(): void
    {
        $h = $this->host();
        Carbon::setTestNow(Carbon::parse('2026-09-20 12:00:00', 'UTC'));
        $this->gift($h, '2026-09-20 12:00:00');
        DB::table('users')->where('id', $h->id)->update(['target_earning_needs_update' => 0]);
        \Modules\AgencyApp\Services\Earnings\TargetEarningCloseLedger::recordUnsettled(9, 2026, null, TargetPeriod::MONTHLY, [$h->id => 'Deadlock found']);

        $b = $this->insertAgency(['bd_id' => 0, 'status' => 1]);
        DB::table('users')->where('id', $h->id)->update(['agency_id' => $b]);

        Carbon::setTestNow(Carbon::parse('2026-10-02 10:00:00', 'UTC'));
        Artisan::call('users:update-salaries');

        $this->assertSame(0, DB::table('user_target_earnings')->where('user_id', $h->id)->where('period_start', '2026-09-01')->count(), 'The retry wrote a September row under the new agency.');
        $record = DB::table('target_earning_unsettled_hosts')->where('user_id', $h->id)->first();
        $this->assertNull($record->settled_at, 'The retry marked settled a window agency A was never paid for.');
        $this->assertNotNull($record->gave_up_at, 'Given up on at once - no retry can settle it - and on the morning report.');
        $this->assertStringContainsString("settle manually for agency {$this->agencyId}", (string) $record->last_error);
    }

    public function test_settle_host_twice_and_open_window(): void
    {
        $h = $this->host();
        Carbon::setTestNow(Carbon::parse('2026-09-20 12:00:00', 'UTC'));
        $this->gift($h, '2026-09-20 12:00:00');
        Carbon::setTestNow(Carbon::parse('2026-10-02 10:00:00', 'UTC'));
        $e1 = Artisan::call('salary:settle-host', ['user_id' => $h->id, '--window-start' => '2026-09-01', '--period' => 'monthly']);
        $s1 = $this->snap($h);
        // A minute later: past the 30-second per-host claim, so the second run
        // really recalculates - and must change nothing.
        Carbon::setTestNow(Carbon::parse('2026-10-02 10:01:00', 'UTC'));
        $e2 = Artisan::call('salary:settle-host', ['user_id' => $h->id, '--window-start' => '2026-09-01', '--period' => 'monthly']);
        $s2 = $this->snap($h);
        $e3 = Artisan::call('salary:settle-host', ['user_id' => $h->id, '--window-start' => '2026-10-01', '--period' => 'monthly']);
        $o3 = trim(Artisan::output());
        $e4 = Artisan::call('salary:settle-host', ['user_id' => $h->id, '--window-start' => '2026-09-05', '--period' => 'monthly']);
        $o4 = trim(Artisan::output());
        $this->assertSame(0, $e1, $o3);
        $this->assertSame(0, $e2);
        $this->assertNotSame(0, $e4, 'A day that does not start a window is refused: ' . $o4);
        $this->assertEquals($s1, $s2);
        $this->assertNotSame(0, $e3);
    }

    public function test_reopen_after_settle_and_giveup(): void
    {
        $h = $this->host();
        Carbon::setTestNow(Carbon::parse('2026-10-02 10:00:00', 'UTC'));
        \Modules\AgencyApp\Services\Earnings\TargetEarningCloseLedger::recordUnsettled(9, 2026, null, TargetPeriod::MONTHLY, [$h->id => 'x']);
        DB::table('target_earning_unsettled_hosts')->where('user_id', $h->id)->update(['attempts' => 6, 'gave_up_at' => now()]);
        \Modules\AgencyApp\Services\Earnings\TargetEarningCloseLedger::recordUnsettled(9, 2026, null, TargetPeriod::MONTHLY, [$h->id => 'y']);
        // A new closing-pass failure for the same window re-opens the record:
        // a fresh retry budget, not given up, not settled, the new error on it.
        $record = DB::table('target_earning_unsettled_hosts')->where('user_id', $h->id)->first();
        $this->assertSame(0, (int) $record->attempts);
        $this->assertNull($record->gave_up_at);
        $this->assertNull($record->settled_at);
        $this->assertSame('y', $record->last_error);
        $this->assertSame(1, DB::table('target_earning_unsettled_hosts')->where('user_id', $h->id)->count(), 'One record per host per window.');
    }
}
