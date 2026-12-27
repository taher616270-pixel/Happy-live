<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\AgencyApp\Entities\MonthlyDiamondReceive;
use Modules\AgencyApp\Entities\Target;
use Modules\AgencyApp\Entities\TargetGeneration;
use App\Models\User;
use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * AgencyAppController::dailyReport() and UserEarningsTrait's sweep
 * (users:update-salaries) both call HostEarningsService::calculateTarget()
 * for the current period, each behind its own 30s Cache::add(). Before this
 * fix the two used different keys ('cache-data-daily-report-{id}' vs
 * 'cache-data-mystore-{id}-{year}-{month}'), so a host opening the host-center
 * screen at the same moment the ten-minute sweep was already mid-flight on him
 * got recomputed by BOTH — a GET running the wallet-crediting engine
 * concurrently with the scheduled sweep it was supposed to yield to.
 *
 * This proves the fix at the level it lives: occupying the SWEEP's bucket
 * (simulating an in-flight users:update-salaries run on this host, this
 * period) must now also block dailyReport's own call, because they share one
 * key. Before the fix dailyReport's separate key was free and it ran anyway.
 */
class DailyReportSweepThrottleKeyUnifiedTest extends AgencyRegressionTestCase
{

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'user_target_earnings', 'monthly_diamond_receives', 'users_joined_agencies',
            'targets', 'settings',
        ] as $table) {
            if (!Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in meow_qa_test.");
            }
        }

        Cache::forever('host_agency', true);

        // Fourth adversarial review, 2026-09-23 (HIGH-4): getTarget()'s salary
        // distribution ratio reads these three keys unconditionally; without
        // them the guard layer this test's request passes through returns 422
        // before the controller ever runs.
        foreach (['diamonds' => '100', 'hours' => '0', 'days' => '0'] as $key => $value) {
            DB::table('settings')->where('key', $key)->delete();
            DB::table('settings')->insert(['key' => $key, 'value' => $value]);
            Cache::forget($key);
        }

        // No purge needed: Target::currentLadder() only ever reads the LATEST
        // generation (voice-room/meow-live-backend#154 step 3), so a fresh
        // TargetGeneration::startNew() call in this test automatically
        // supersedes whatever an earlier test left behind - and `targets`
        // is DELETE-blocked by trigger now anyway.
        TargetGeneration::startNew([[
            'diamonds'      => 500_000,
            'usd'           => 20,
            'agency_share'  => 10,
            'db_percentage' => 3,
            'hours'         => 999999,
            'days'          => 999999,
        ]], \Carbon\Carbon::create(2020, 1, 1));
    }

    public function test_a_sweep_already_claiming_the_period_blocks_daily_report_too(): void
    {
        $agencyId = $this->insertAgency();

        $host = $this->makeUser(['agency_id' => $agencyId, 'type_user' => 1]);

        UsersJoinedAgency::create([
            'agency_id' => $agencyId,
            'user_id'   => $host->id,
            'type'      => UsersJoinedAgency::JOINED_AS_MEMBER,
            'join_date' => now()->subMonth(),
        ]);

        MonthlyDiamondReceive::create([
            'user_id'                  => $host->id,
            'agency_id'                => $agencyId,
            'month'                    => now()->month,
            'year'                     => now()->year,
            'monthly_diamond_received' => 600_000,
        ]);

        // Simulate users:update-salaries already mid-flight on this exact host
        // and period — the bucket UserEarningsTrait::calculateUserSalary()
        // claims for the anchor===null (current period) case.
        $now = now();
        Cache::put("cache-data-mystore-{$host->id}-{$now->year}-{$now->month}", true, now()->addSeconds(30));

        $token = $host->createToken('qa')->plainTextToken;
        Cache::forget('latest_token_id_' . $host->id);

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/agencies/host-reports', [
                'month' => now()->format('m'),
                'year'  => now()->year,
            ]);

        $response->assertOk();

        $this->assertSame(
            0,
            DB::table('user_target_earnings')
                ->where('user_id', $host->id)
                ->where('month', now()->month)
                ->where('year', now()->year)
                ->count(),
            'dailyReport() ran HostEarningsService::calculateTarget() even though the sweep '
            . 'had already claimed this host for this exact period — the two endpoints do not '
            . 'share a throttle bucket.'
        );
    }
}
