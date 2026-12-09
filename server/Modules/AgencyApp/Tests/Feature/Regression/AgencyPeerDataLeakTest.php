<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Peer-to-peer report data leak inside the same agency.
 *
 * Targets:
 *   GET /api/host-report/{id}
 *     app/Domain/Services/AgencyService::hostReport
 *
 * The endpoint previously scoped the request by MEMBERSHIP ($user->agency_id / $user->agency belongsTo relation), so any regular host in an
 * agency could read another host's monthly performance report: a peer data leak between competing hosts of the same agency.
 *
 * The fix scopes it by OWNERSHIP ($user->ownAgency) or the host viewing their own record. This test proves a plain member is rejected
 * from a peer's host-report, but allowed on their own.
 *
 * Runs against real MySQL (see RegressionTestCase).
 */
class AgencyPeerDataLeakTest extends AgencyRegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['personal_access_tokens', 'agency_user_jobs', 'charges', 'profiles'] as $t) {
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

    // ---- host-report/{id} --------------------------------------------------

    public function test_plain_member_cannot_see_a_peer_host_report(): void
    {
        $owner  = $this->makeUser();
        $agency = $this->insertAgency(['app_owner_id' => $owner->id, 'type' => 1]);

        $me   = $this->makeUser();
        $peer = $this->makeUser();
        DB::table('users')->whereIn('id', [$me->id, $peer->id])->update(['agency_id' => $agency]);

        $res = $this->actingAsUser($me)->getJson('/api/host-report/' . $peer->id);

        $res->assertJsonPath('success', false);
        $this->assertNotSame(200, $res->getStatusCode(),
            "A plain member must NOT read a peer host's report just for sharing the same agency membership.");
    }

    public function test_plain_member_can_see_own_host_report(): void
    {
        $owner  = $this->makeUser();
        $agency = $this->insertAgency(['app_owner_id' => $owner->id, 'type' => 1]);

        $me = $this->makeUser();
        DB::table('users')->where('id', $me->id)->update(['agency_id' => $agency]);

        $res = $this->actingAsUser($me)->getJson('/api/host-report/' . $me->id);

        $res->assertStatus(200);
        $res->assertJsonPath('success', true);
    }
}
