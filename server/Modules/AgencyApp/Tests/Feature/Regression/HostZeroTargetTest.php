<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\AgencyApp\Entities\Target;
use Modules\AgencyApp\Entities\TargetGeneration;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * POST /api/agencies/host-reports (AgencyAppController::dailyReport ->
 * AgencyService::dailyReport) must still return the first target tier as
 * `next_target` for a host who has received zero diamonds this month —
 * otherwise the app has no number to show for "diamonds left to the first
 * target" and falls back to an all-zero grid with no encouragement.
 *
 * AgencyService::dailyReport (~line 802) already handles this: when there is
 * no UserTarget row for the current month (which is exactly what happens at
 * zero diamonds — RegularTarget::getTarget(0) finds no tier with
 * diamonds <= 0, so HostEarningsService::calculateRegularTarget() takes the
 * "no target" branch and never upserts a UserTarget row), `$currentTargetTier`
 * is null and `$nextTier` falls back to `Target::orderBy('diamonds')->first()`
 * — the lowest tier — instead of "one above the current tier". This test
 * proves that fallback actually reaches the API response.
 */
class HostZeroTargetTest extends AgencyRegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['agency_join_requests', 'gift_logs', 'user_target_earnings', 'live_times', 'user_target', 'targets'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in meow_qa_test.");
            }
        }

        // Never configured here before (third adversarial review, 2026-09-23):
        // this test's host has zero diamonds, so the OLD code path never
        // reached RegularTarget::resolveWeights() at all (the "no target"
        // branch skips it entirely) - the test passed by accident of never
        // exercising the check, not because these settings were ever valid.
        // dailyReport() now validates them unconditionally, on every request,
        // before the dedup cache gate (blocker 4) - correctly independent of
        // whether the host has a target, so this test must configure them
        // like every other test that goes through this endpoint already does.
        foreach (['diamonds' => '100', 'hours' => '0', 'days' => '0'] as $key => $value) {
            DB::table('settings')->where('key', $key)->delete();
            DB::table('settings')->insert(['key' => $key, 'value' => $value]);
            Cache::forget($key);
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

    /**
     * FIXTURE ONLY, adversarial review 2026-09-23 (#154 step 6): a raw
     * DB::table('targets')->insertGetId() with no generation_id is refused
     * by 2026_09_23_030000's insert-only trigger - TargetGeneration::
     * startNew() is the only way to write a tier now. Same single tier, same
     * values (app_profit_percentage=20 is what the model's own remainder
     * hook computes from usd=50/agency_share=20/db_percentage=10 anyway, so
     * routing through Target::create() changes nothing here), still the
     * lowest possible diamond count so it wins the
     * `Target::currentLadderQuery()->orderBy('diamonds')->first()` fallback
     * regardless of what else is seeded.
     */
    private function insertLowestTarget(): int
    {
        $generation = TargetGeneration::startNew([[
            'level' => 1,
            'diamonds' => 1,
            'minuts' => 0,
            'hours' => 10,
            'days' => 5,
            'usd' => 50,
            'coin' => 0,
            'moment' => '1,1,1',
            'reel' => '1,1,1',
            'agency_share' => 20,
            'app_profit_percentage' => 20,
            'db_percentage' => 10,
        ]], now()->subHour());

        return (int) $generation->tiers()->first()->id;
    }

    public function test_host_with_zero_diamonds_this_month_still_gets_first_target_as_next_target(): void
    {
        $targetId = $this->insertLowestTarget();

        $owner = User::factory()->create();
        $agencyId = $this->insertAgency(['app_owner_id' => $owner->id]);
        // monthly_diamond_received is left at its column default (0) —
        // passing 0 explicitly through the factory would route through
        // User::setMonthlyDiamondReceivedAttribute(), which writes a
        // monthly_diamond_receives row keyed by user_id before the user
        // has been persisted (no id yet), failing with a NULL user_id.
        $host = User::factory()->create(['agency_id' => $agencyId]);
        $this->approveMembership($host->id, $agencyId);

        // No gift_logs, no live_times, no prior UserTarget row for this
        // month: this is the exact state of a brand-new host who never
        // opened a room or received a gift.
        $this->assertSame(0, (int) DB::table('user_target')
            ->where('user_id', $host->id)
            ->count(), 'precondition: no UserTarget row must exist yet for this month');

        $res = $this->actingAsUser($host)->postJson('/api/agencies/host-reports', [
            'month' => now()->format('m'),
            'year' => now()->year,
        ]);

        $res->assertStatus(200);
        $res->assertJsonPath('data.is_current_achieved', false);
        $res->assertJsonPath('data.current_target', null);
        $res->assertJsonPath('data.achieved_diamonds', 0);
        $res->assertJsonPath('data.percentage_achieved', 0);

        $firstTier = Target::query()->find($targetId);

        // Whole-number floats survive the response's JSON round-trip as bare
        // ints (json_encode drops the ".0" without JSON_PRESERVE_ZERO_FRACTION),
        // so assert against the same int the client will actually decode.
        $res->assertJsonPath('data.next_target.level', $firstTier->level);
        $res->assertJsonPath('data.next_target.diamonds', (int) $firstTier->diamonds);
        $res->assertJsonPath('data.next_target.remaining_diamonds', (int) $firstTier->diamonds);
    }
}
