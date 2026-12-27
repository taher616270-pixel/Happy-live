<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * POST /api/agencies/host-reports (AgencyAppController::dailyReport) must
 * derive the agency strictly from the authenticated user's token, never from
 * client input.
 *
 * Root cause: the controller used `request()->agency_id ?? $user->agency_id`,
 * trusting a client-supplied agency_id, and the mobile app
 * (agency_host_report_bloc.dart) was even sending the user's own id in that
 * field instead of an agency id.
 *
 * Empirically confirmed against meow_qa_test before this fix: because every
 * downstream query (GiftLogRepository::getByDaily,
 * User::getSalaryInfoByMonth2, LeaveAgencyRequestRepository::getRequest)
 * filters by (the caller's own user_id) AND agency_id, a forged agency_id
 * could never pull a peer's or another agency's data — the AND on the
 * caller's own id blocks that. The only observable effect was that the
 * caller's OWN report would zero out (no gift_log/salary rows match a
 * agency_id they never actually earned under). So this was a value/filter
 * bug, not a cross-tenant data leak. Still worth hard-closing: trusting
 * unvalidated client input for a value that must always equal
 * `$user->agency_id` is a foot-gun, and it was already silently corrupting
 * the mobile app's own host-center numbers.
 *
 * Fix: the controller now hard-codes `$agencyId = $user->agency_id`,
 * ignoring any agency_id in the request body entirely.
 */
class DailyReportAgencyScopeTest extends AgencyRegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['agency_join_requests', 'gift_logs', 'user_target_earnings', 'live_times', 'settings'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in meow_qa_test.");
            }
        }

        // Fourth adversarial review, 2026-09-23 (HIGH-4): getTarget()'s salary
        // distribution ratio reads these three keys unconditionally; without
        // them the guard layer these requests pass through returns 422 before
        // the controller ever runs.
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

    private function makeHostInAgency(int $agencyId, int $diamonds): User
    {
        $now = now();
        $host = User::factory()->create(['agency_id' => $agencyId]);
        $this->approveMembership($host->id, $agencyId);
        $this->giveDiamonds($host->id, $agencyId, $diamonds);
        return $host;
    }

    private function approveMembership(int $userId, int $agencyId): void
    {
        DB::table('agency_join_requests')->insert([
            'user_id' => $userId, 'agency_id' => $agencyId, 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function giveDiamonds(int $receiverId, int $agencyId, int $diamonds): void
    {
        $now = now();
        DB::table('gift_logs')->insert([
            'type' => 2, 'giftId' => 1, 'giftName' => 'QA', 'giftNum' => 1,
            'giftPrice' => $diamonds, 'roomowner_id' => 0, 'sender_id' => 0,
            'receiver_id' => $receiverId, 'agency_id' => $agencyId,
            'is_play' => 2, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    public function test_foreign_agency_id_in_request_is_ignored(): void
    {
        $victimOwner = User::factory()->create();
        $victimAgencyId = $this->insertAgency(['app_owner_id' => $victimOwner->id]);
        $this->makeHostInAgency($victimAgencyId, 9999);

        $attackerOwner = User::factory()->create();
        $attackerAgencyId = $this->insertAgency(['app_owner_id' => $attackerOwner->id]);
        $attacker = $this->makeHostInAgency($attackerAgencyId, 111);

        $res = $this->actingAsUser($attacker)->postJson('/api/agencies/host-reports', [
            'agency_id' => $victimAgencyId,
            'month' => now()->format('m'),
            'year' => now()->year,
        ]);

        $res->assertStatus(200);
        $res->assertJsonPath('data.diamonds', '111');
    }

    public function test_no_agency_id_in_request_returns_own_current_agency_report(): void
    {
        $owner = User::factory()->create();
        $agencyId = $this->insertAgency(['app_owner_id' => $owner->id]);
        $host = $this->makeHostInAgency($agencyId, 250);

        $res = $this->actingAsUser($host)->postJson('/api/agencies/host-reports', [
            'month' => now()->format('m'),
            'year' => now()->year,
        ]);

        $res->assertStatus(200);
        $res->assertJsonPath('data.diamonds', '250');
    }

    public function test_report_follows_hosts_current_agency_after_switch(): void
    {
        $oldOwner = User::factory()->create();
        $oldAgencyId = $this->insertAgency(['app_owner_id' => $oldOwner->id]);
        $host = $this->makeHostInAgency($oldAgencyId, 500);

        $newOwner = User::factory()->create();
        $newAgencyId = $this->insertAgency(['app_owner_id' => $newOwner->id]);
        DB::table('users')->where('id', $host->id)->update(['agency_id' => $newAgencyId]);
        $this->approveMembership($host->id, $newAgencyId);
        $this->giveDiamonds($host->id, $newAgencyId, 42);

        $res = $this->actingAsUser($host)->postJson('/api/agencies/host-reports', [
            'agency_id' => $oldAgencyId,
            'month' => now()->format('m'),
            'year' => now()->year,
        ]);

        $res->assertStatus(200);
        $res->assertJsonPath('data.diamonds', '42');
    }
}
