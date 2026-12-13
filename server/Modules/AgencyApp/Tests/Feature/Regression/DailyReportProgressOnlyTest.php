<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\AgencyApp\Entities\MonthlyDiamondReceive;
use Modules\AgencyApp\Entities\TargetGeneration;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;

/**
 * voice-room/meow-live-backend#192: the last "read moves money" path after
 * the fixes in ReadEndpointMustNotMoveMoneyTest (user-statistics, my-store,
 * bootstrap). POST /api/agencies/host-reports
 * (AgencyAppController::dailyReport) called HostEarningsService::
 * calculateTarget() inline on every request not throttled by the 30-second
 * Cache::add() - the same UserEarningsObserver-credits-the-wallet trigger,
 * on an endpoint whose only job is to render a report.
 *
 * NOT a call-site deletion: AgencyHostCenterTargetPeriodTest needs today's
 * user_target row to exist on a sub-monthly period, or current_target/
 * next_target silently show the last window that happened to hit a tier
 * (a quiet day showing yesterday's tier as "next" was the owner's original
 * report). HostEarningsService::updateProgressOnly() is the split: it
 * refreshes user_target for the current window ONLY, and never opens a
 * transaction, locks a salary row, or writes user_target_earnings - proven here by
 * BOTH directions at once: money must not move, AND the progress row this
 * endpoint exists to keep fresh must still be written.
 */
class DailyReportProgressOnlyTest extends AgencyRegressionTestCase
{
    private const TIER_DIAMONDS = 500_000;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'user_target_earnings', 'user_target', 'monthly_diamond_receives',
            'users_joined_agencies', 'agency_join_requests', 'targets',
            'settings', 'users_wallets', 'wallet_logs',
        ] as $table) {
            if (!Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in meow_qa_test.");
            }
        }

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);

        $this->setSetting('timezone', 'UTC');
        // diamonds+hours+days sums to 100 (owner, 2026-09-23).
        $this->setSetting('diamonds', '40');
        $this->setSetting('hours', '25');
        $this->setSetting('days', '35');
        $this->setSetting('agency_target_diamonds_per_usd', '1000');
        $this->setSetting('all_target_or_nothing', 'false');

        // TargetGeneration::startNew(), not Target::create(): a tier row can
        // never be inserted without a generation any more (voice-room/
        // meow-live-backend#154 step 3). No purge needed: Target::
        // currentLadder() only ever reads the LATEST generation, so this
        // supersedes whatever an earlier test left behind.
        TargetGeneration::startNew([[
            'diamonds'      => self::TIER_DIAMONDS,
            'usd'           => 20,
            'agency_share'  => 10,
            'db_percentage' => 3,
            'hours'         => 999999,
            'days'          => 999999,
        ]], \Carbon\Carbon::create(2020, 1, 1));
    }

    private function setSetting(string $key, string $value): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => $key],
            ['value' => $value, 'created_at' => now(), 'updated_at' => now()]
        );
        Cache::forget($key);
    }

    private function walletBalance(int $userId): float
    {
        return (float) wallet_available_by_user($userId);
    }

    /** @return \App\Models\User a host joined to a fresh agency, with accumulated-but-unswept diamonds. */
    private function hostWithUnsweptDiamonds(int $diamonds): \App\Models\User
    {
        $agencyId = $this->insertAgency();

        $host = $this->makeUser([
            'agency_id'         => $agencyId,
            'type_user'         => 1,
            'target_earning_needs_update' => 0,
        ]);

        // Both rows AgencyService::dailyReport() and HostEarningsService's
        // join-date read need - AgencyHostCenterTargetPeriodTest::seedHost()
        // seeds the identical pair.
        DB::table('agency_join_requests')->insert([
            'user_id' => $host->id, 'agency_id' => $agencyId, 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        UsersJoinedAgency::create([
            'agency_id' => $agencyId,
            'user_id'   => $host->id,
            'type'      => UsersJoinedAgency::JOINED_AS_MEMBER,
            'join_date' => now()->subMonth(),
        ]);

        // The diamonds a real gift would have accumulated since the last
        // ten-minute sweep - nothing has recalculated this host's salary yet.
        MonthlyDiamondReceive::create([
            'user_id'                  => $host->id,
            'agency_id'                => $agencyId,
            'month'                    => now()->month,
            'year'                     => now()->year,
            'monthly_diamond_received' => $diamonds,
        ]);

        return $host->fresh();
    }

    private function callDailyReport(): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/agencies/host-reports', [
            'month' => now()->format('m'),
            'year'  => now()->year,
        ]);
    }

    /**
     * RED before the fix: dailyReport() called calculateTarget() inline,
     * which wrote user_target_earnings and let UserEarningsObserver credit the
     * wallet from a plain GET/POST report request.
     */
    public function test_daily_report_does_not_move_wallet_money(): void
    {
        $host = $this->hostWithUnsweptDiamonds(self::TIER_DIAMONDS + 100_000);

        $this->assertNull(
            UserTargetEarning::where('user_id', $host->id)->first(),
            'Sanity check: this host must not have a salary row before the request.'
        );

        $balanceBefore = $this->walletBalance($host->id);

        Sanctum::actingAs($host);
        $response = $this->callDailyReport();
        $response->assertOk();

        $balanceAfter = $this->walletBalance($host->id);

        $this->assertSame(
            $balanceBefore,
            $balanceAfter,
            'POST /api/agencies/host-reports moved wallet money: it ran a '
            . 'wallet-writing path from a report request.'
        );
        $this->assertNull(
            UserTargetEarning::where('user_id', $host->id)->first(),
            'POST /api/agencies/host-reports wrote a user_target_earnings row.'
        );
    }

    /**
     * The other half of the split, proven in the SAME endpoint call: this is
     * not "the call was deleted" (which would satisfy the test above by
     * accident while breaking AgencyHostCenterTargetPeriodTest) - the current
     * window's user_target row must still exist afterward.
     */
    public function test_daily_report_still_refreshes_the_current_window_progress_row(): void
    {
        $host = $this->hostWithUnsweptDiamonds(self::TIER_DIAMONDS + 100_000);

        $this->assertSame(0, DB::table('user_target')->where('user_id', $host->id)->count());

        Sanctum::actingAs($host);
        $response = $this->callDailyReport();
        $response->assertOk();

        $this->assertSame(
            1,
            DB::table('user_target')->where('user_id', $host->id)->count(),
            'POST /api/agencies/host-reports must still refresh the current '
            . "window's user_target row (voice-room/meow-live-backend#192) - "
            . 'removing the call outright (rather than splitting it) breaks '
            . 'AgencyHostCenterTargetPeriodTest.'
        );
    }

    /**
     * Adam 11-14 (M13): a member whose stored label is 3 (a charge agency's owner, or a stale label) is a host of his agency: his window's
     * progress row is refreshed like any host's (agencies 1.7.66 dropped `type_user == 3` from updateProgressOnly's gate).
     */
    public function test_daily_report_refreshes_the_progress_row_of_a_member_labelled_3(): void
    {
        $host = $this->hostWithUnsweptDiamonds(self::TIER_DIAMONDS + 100_000);
        DB::table('users')->where('id', $host->id)->update(['type_user' => 3]);

        Sanctum::actingAs($host->fresh());
        $this->callDailyReport()->assertOk();

        $this->assertSame(1, DB::table('user_target')->where('user_id', $host->id)->count(), 'the member labelled 3 is a host: his progress row is written');
        $this->assertNull(UserTargetEarning::where('user_id', $host->id)->first(), 'and still no salary row from a report');
    }

    /**
     * A host who has not reached any tier this window (a quiet window) must
     * get NO user_target row - creating an empty one would make
     * current_target render as an object instead of the null
     * AgencyHostCenterTargetPeriodTest asserts for a quiet day.
     */
    public function test_daily_report_writes_no_progress_row_on_a_quiet_window(): void
    {
        $host = $this->hostWithUnsweptDiamonds(1);

        Sanctum::actingAs($host);
        $response = $this->callDailyReport();
        $response->assertOk();

        $this->assertSame(
            0,
            DB::table('user_target')->where('user_id', $host->id)->count(),
            'A quiet window (no tier reached) must leave user_target untouched, '
            . 'exactly like the achieved-branch-only write calculateTarget() '
            . 'has always done.'
        );
    }
}
