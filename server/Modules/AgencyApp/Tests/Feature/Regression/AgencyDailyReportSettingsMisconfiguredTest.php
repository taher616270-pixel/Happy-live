<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use App\Helpers\Common;
use Modules\AgencyApp\Entities\TargetGeneration;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * POST /api/agencies/host-reports (AgencyAppController::dailyReport) when the
 * Salary Distribution Ratio settings (diamonds+hours+days) do not sum to 100
 * (voice-room/meow-live-backend#154, adversarial review 2026-09-23).
 *
 * RegularTarget::resolveWeights() refuses to price anyone in that state by
 * throwing \DomainException - a real admin misconfiguration, not a per-host
 * failure. dailyReport()'s catch around HostEarningsService::calculateTarget()
 * only knew about DiamondsConsumedDuringEarningPass, so this exception
 * propagated uncaught into a raw 500 on the one report every agency host
 * reads daily. The fix must not turn into the opposite mistake either - a
 * silent 200 with an empty/zero report would look exactly like "no target
 * yet" rather than "the settings are broken".
 */
class AgencyDailyReportSettingsMisconfiguredTest extends AgencyRegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['agency_join_requests', 'targets', 'target_generations', 'settings'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }
    }

    private function actingAsUser(User $user): self
    {
        $token = $user->createToken('qa')->plainTextToken;
        Cache::forget('latest_token_id_' . $user->id);
        return $this->withHeader('Authorization', 'Bearer ' . $token);
    }

    private function approveMembership(int $userId, int $agencyId): void
    {
        DB::table('agency_join_requests')->insert([
            'user_id' => $userId, 'agency_id' => $agencyId, 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** diamonds+hours+days sums to 60, not 100 - the exact drift resolveWeights() refuses. */
    private function misconfigureWeights(): void
    {
        foreach (['diamonds' => '60', 'hours' => '0', 'days' => '0'] as $key => $value) {
            DB::table('settings')->where('key', $key)->delete();
            DB::table('settings')->insert(['key' => $key, 'value' => $value]);
            Cache::forget($key);
        }

        DB::table('settings')->where('key', \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY)->delete();
        DB::table('settings')->insert(['key' => \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY, 'value' => '1000']);
        Cache::forget(\Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY);
    }

    public function test_a_misconfigured_salary_ratio_returns_a_clear_error_not_a_500_or_a_silent_zero(): void
    {
        $this->misconfigureWeights();

        // diamonds threshold 0: matches a brand-new host with monthly_diamond_received
        // still at its column default, so getTarget() finds a real tier and
        // calculateRegularTarget() actually reaches resolveWeights().
        TargetGeneration::startNew([[
            'diamonds' => 0, 'usd' => 50, 'hours' => 0, 'days' => 0,
            'agency_share' => 20, 'app_profit_percentage' => 20, 'db_percentage' => 10,
        ]], now()->subHour());

        $owner = User::factory()->create();
        $agencyId = $this->insertAgency(['app_owner_id' => $owner->id]);
        $host = User::factory()->create(['agency_id' => $agencyId]);
        $this->approveMembership($host->id, $agencyId);

        $res = $this->actingAsUser($host)->postJson('/api/agencies/host-reports', [
            'month' => now()->format('m'),
            'year' => now()->year,
        ]);

        $res->assertStatus(422);
        $res->assertJsonPath('success', false);
        $res->assertJsonPath('message', __('earnings_distribution_ratio_misconfigured'));
    }

    /**
     * PROOF (second adversarial review, 2026-09-23): the check above used to
     * live INSIDE the `Cache::add(...30s)` dedup gate, so it only ever ran
     * for the one request that won that race - every other request in the
     * same 30-second window (any concurrent host, or every host for 30
     * seconds after users:update-salaries sweeps them, since the sweep
     * shares this exact cache-key bucket) fell straight through to a plain
     * 200 with an all-zero report instead of the 422. Pre-taking the same
     * cache key before calling the endpoint reproduces exactly that race.
     */
    public function test_the_422_still_fires_even_when_the_dedup_cache_key_is_already_taken(): void
    {
        $this->misconfigureWeights();

        TargetGeneration::startNew([[
            'diamonds' => 0, 'usd' => 50, 'hours' => 0, 'days' => 0,
            'agency_share' => 20, 'app_profit_percentage' => 20, 'db_percentage' => 10,
        ]], now()->subHour());

        $owner = User::factory()->create();
        $agencyId = $this->insertAgency(['app_owner_id' => $owner->id]);
        $host = User::factory()->create(['agency_id' => $agencyId]);
        $this->approveMembership($host->id, $agencyId);

        $now = now();
        $cacheKey = "cache-data-mystore-{$host->id}-{$now->year}-{$now->month}";
        Cache::add($cacheKey, true, now()->addSeconds(30));
        $this->assertFalse(Cache::add($cacheKey, true, now()->addSeconds(30)),
            'precondition: the dedup key is already taken, exactly like a request racing the scheduled sweep');

        $res = $this->actingAsUser($host)->postJson('/api/agencies/host-reports', [
            'month' => now()->format('m'),
            'year' => now()->year,
        ]);

        $res->assertStatus(422);
        $res->assertJsonPath('success', false);
        $res->assertJsonPath('message', __('earnings_distribution_ratio_misconfigured'));
    }
}
