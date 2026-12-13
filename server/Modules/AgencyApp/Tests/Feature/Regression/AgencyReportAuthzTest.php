<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cross-member data leak guard for the agency reporting endpoints.
 *
 * Targets (Modules/AgencyApp/Http/Controllers/Api/V2/AgencyAppController.php):
 *   GET  /api/agency-last-thirty-day?uid=       -> agency_last_thirty_day
 *   GET  /api/agency-total-reports?agency_id=    -> agency_total_reports
 *   POST /api/agencies/history-data-agency       -> historyDataAgency
 *
 * Root cause fixed: `canAccessAgency()` used to grant access to ANY regular
 * member whose `agency_id` matched the target agency (`$user->agency_id ===
 * $agencyId`), so a plain host could pull a peer's report just by knowing
 * their uid/agency id. `historyDataAgency()` additionally had NO authorization
 * check at all, exposing every co-worker's real dollar earnings
 * (AgencyHostReportResource::total_used) to any member who could guess/brute
 * month+year.
 *
 * After the fix, `canAccessAgency()` only allows: app admin, the agency owner
 * (`ownAgency`), or a `requestManger` job row. `canViewUserReport()` still lets
 * a user read their own report via the self-check that runs before
 * `canAccessAgency()` is ever consulted.
 */
class AgencyReportAuthzTest extends AgencyRegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['agency_user_jobs', 'live_times', 'gift_logs', 'user_target_earnings', 'agency_target_earnings', 'monthly_diamond_receives'] as $t) {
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

    /**
     * `uid` on users is a unique unsignedBigInteger, not a string token — the
     * user's own auto-increment id is a trivially unique value for it.
     */
    private function makeUserWithUid(array $attrs = []): User
    {
        $user = $this->makeUser($attrs);
        $user->forceFill(['uid' => $user->id])->save();
        return $user;
    }

    /** @return array{0: User, 1: int} */
    private function makeAgencyWithOwner(): array
    {
        $owner = $this->makeUserWithUid();
        $agencyId = $this->insertAgency(['app_owner_id' => $owner->id]);
        $owner->forceFill(['agency_id' => $agencyId])->save();
        return [$owner, $agencyId];
    }

    private function makeMember(int $agencyId): User
    {
        return $this->makeUserWithUid(['agency_id' => $agencyId]);
    }

    private function makeRequestManager(int $agencyId): User
    {
        $manager = $this->makeUserWithUid(['agency_id' => $agencyId]);
        DB::table('agency_user_jobs')->insert([
            'agency_id'  => $agencyId,
            'user_id'    => $manager->id,
            'type'       => 'requestManger',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        return $manager;
    }

    // ---- agency_last_thirty_day --------------------------------------------

    public function test_regular_member_cannot_view_a_peers_thirty_day_report(): void
    {
        [, $agencyId] = $this->makeAgencyWithOwner();
        $me = $this->makeMember($agencyId);
        $peer = $this->makeMember($agencyId);

        $res = $this->actingAsUser($me)->getJson('/api/agency-last-thirty-day?uid=' . $peer->uid);

        $res->assertStatus(403);
    }

    public function test_regular_member_can_still_view_their_own_thirty_day_report(): void
    {
        [, $agencyId] = $this->makeAgencyWithOwner();
        $me = $this->makeMember($agencyId);

        $res = $this->actingAsUser($me)->getJson('/api/agency-last-thirty-day?uid=' . $me->uid);

        $res->assertStatus(200);
    }

    public function test_agency_owner_can_view_a_hosts_thirty_day_report(): void
    {
        [$owner, $agencyId] = $this->makeAgencyWithOwner();
        $host = $this->makeMember($agencyId);

        $res = $this->actingAsUser($owner)->getJson('/api/agency-last-thirty-day?uid=' . $host->uid);

        $res->assertStatus(200);
    }

    public function test_request_manager_can_view_a_hosts_thirty_day_report(): void
    {
        [, $agencyId] = $this->makeAgencyWithOwner();
        $manager = $this->makeRequestManager($agencyId);
        $host = $this->makeMember($agencyId);

        $res = $this->actingAsUser($manager)->getJson('/api/agency-last-thirty-day?uid=' . $host->uid);

        $res->assertStatus(200);
    }

    // ---- history-data-agency ------------------------------------------------

    public function test_regular_member_cannot_call_history_data_agency(): void
    {
        [, $agencyId] = $this->makeAgencyWithOwner();
        $me = $this->makeMember($agencyId);

        $res = $this->actingAsUser($me)->postJson('/api/agencies/history-data-agency', [
            'month' => now()->month,
            'year'  => now()->year,
        ]);

        $res->assertStatus(403);
    }

    public function test_agency_owner_can_call_history_data_agency(): void
    {
        [$owner, ] = $this->makeAgencyWithOwner();

        $res = $this->actingAsUser($owner)->postJson('/api/agencies/history-data-agency', [
            'month' => now()->month,
            'year'  => now()->year,
        ]);

        $res->assertStatus(200);
    }
}
