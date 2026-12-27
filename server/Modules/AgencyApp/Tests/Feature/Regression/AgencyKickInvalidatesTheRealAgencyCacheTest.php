<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use App\Models\Admin;
use Modules\AgencyApp\Entities\Agency;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * voice-room/meow-live-backend#249.
 *
 * UserHandling::kickUserFromAgency() zeroes users.agency_id. The admin
 * kickFromAgency() then invalidated `agency_` . $user->agency_id - agency 0 -
 * so the real agency's cached profile (`agency_{id}`: admins, owner) stayed
 * stale for its 600s TTL. The other kick paths (profile kick, grid action,
 * V1/V2 app kicks, leave-request approval) invalidated nothing at all.
 *
 * Every test seeds the real agency's keys, kicks, and asserts they are gone -
 * the shape the bug leaves behind is "agency_{id} still cached after a kick".
 */
class AgencyKickInvalidatesTheRealAgencyCacheTest extends AgencyRegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['users_joined_agencies', 'user_target_earnings', 'agency_user_jobs'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }
    }

    private function makeAgency(): int
    {
        return $this->insertAgency(['app_owner_id' => random_int(10_000_000, 999_999_999)]);
    }

    private function makeMember(int $agencyId)
    {
        $member = $this->makeUser(['agency_id' => $agencyId, 'type_user' => 1, 'is_host' => 1]);

        DB::table('users_joined_agencies')->insert([
            'user_id'    => $member->id,
            'agency_id'  => $agencyId,
            'type'       => 2,
            'join_date'  => now()->subDays(3),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $member;
    }

    /** @return list<string> */
    private function seedAgencyCache(int $agencyId): array
    {
        $keys = [
            "agency_{$agencyId}_v2",
            "agency_{$agencyId}_members_v2_page_1",
            "agency_details_v2_{$agencyId}_" . date('Y') . '_' . (int) date('n'),
        ];

        foreach ($keys as $key) {
            Cache::put($key, 'stale', 600);
        }

        return $keys;
    }

    private function assertAgencyCacheCleared(array $keys): void
    {
        foreach ($keys as $key) {
            $this->assertFalse(Cache::has($key), "{$key} is still cached after the kick - the real agency was never invalidated.");
        }
    }

    private function makeSuperAdmin(): Admin
    {
        $suffix = uniqid();

        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-kick-' . $suffix,
            'password'   => bcrypt('x'),
            'name'       => 'QA-KICK',
            'type'       => 'employee',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('admin_role_users')->insert([
            'role_id'    => $this->adminRoleId('administrator'),
            'user_id'    => $adminId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Admin::find($adminId);
    }

    public function test_admin_kick_invalidates_the_agency_the_member_was_kicked_from(): void
    {
        $agencyId = $this->makeAgency();
        $member = $this->makeMember($agencyId);
        $keys = $this->seedAgencyCache($agencyId);

        $response = $this->actingAs($this->makeSuperAdmin(), 'admin')
            ->post("admin/agencies/kick/{$member->id}");

        $response->assertOk()->assertJson(['status' => true]);
        $this->assertSame(0, (int) $member->fresh()->agency_id);
        $this->assertAgencyCacheCleared($keys);
    }

    public function test_every_kick_path_invalidates_the_real_agency_and_closes_its_membership(): void
    {
        $agencyId = $this->makeAgency();
        $member = $this->makeMember($agencyId);
        $keys = $this->seedAgencyCache($agencyId);

        app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->kickUserFromAgency($member, 1);

        $this->assertSame(0, (int) $member->fresh()->agency_id);
        $this->assertAgencyCacheCleared($keys);
        $this->assertNotNull(
            DB::table('users_joined_agencies')
                ->where(['user_id' => $member->id, 'agency_id' => $agencyId, 'type' => 2])
                ->value('leave_date'),
            'the membership row of the agency the user was kicked from must be closed'
        );
    }

    public function test_deleting_an_agency_invalidates_its_cache_once_every_member_is_detached(): void
    {
        $agencyId = $this->makeAgency();
        $members = [$this->makeMember($agencyId), $this->makeMember($agencyId)];
        $keys = $this->seedAgencyCache($agencyId);

        app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->kickOfAllUsersFromAgency(Agency::withoutGlobalScopes()->findOrFail($agencyId));

        foreach ($members as $member) {
            $this->assertSame(0, (int) $member->fresh()->agency_id);
        }
        $this->assertAgencyCacheCleared($keys);
    }
}
