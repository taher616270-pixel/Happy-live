<?php

namespace Modules\AgencyApp\Tests\Feature\Admin;

use App\Admin\Controllers\RoleControllerNew;
use App\Models\Admin;
use App\Models\Role;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Concerns\ThrowsWhenARoleIsAboutToBeDeleted;
use Tests\TestCase;

/**
 * Owner audit (2026-09-24), item 4: RoleDestroyFlushesPermissionCacheAfterThe
 * DeleteTest only exercises the success path of RoleControllerNew::destroy()'s
 * try/finally — mutating it from try/finally to sequential calls (revoke,
 * then parent::destroy(), then an unconditional flush after) still passes that
 * test, because success never takes the "something in the try threw" branch
 * the finally exists for.
 *
 * That branch is reachable for real: UserRoleRewardHelper::
 * revokeRewardsFromAllUsersForRole() runs BEFORE parent::destroy() and is not
 * itself wrapped in any catch — a failure while revoking one holder's rewards
 * (a bad reward row, a DB hiccup on the revoke side) must still leave
 * flushAllCachedPermissions() run, or a role deletion that partially applied
 * would additionally leave a stale permission cache for
 * PERMISSION_CACHE_TTL. Simulated here with a UserHistoryReward::deleting
 * listener — the cheapest real throw site inside revokeRewardsFromAllUsers
 * ForRole(), reached without needing to fake Encore's admin-panel rendering
 * pipeline at all.
 */
class RoleControllerNewDestroyStillFlushesWhenPermissionCheckAbortsTest extends TestCase
{
    use ProvisionsAdminRbac;
    use ThrowsWhenARoleIsAboutToBeDeleted;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the real MySQL test DB');
        }

        $this->loginAsSuperAdmin();
    }

    private function loginAsSuperAdmin(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-rcn-throw-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA-RCN-THROW',
            'type'       => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs(Admin::find($adminId), 'admin');
    }

    public function test_destroy_still_flushes_the_permission_cache_when_revoking_rewards_throws(): void
    {
        $roleId = $this->adminRoleId('qa-rcn-throw-role-' . uniqid(), [
            'name' => 'QA-RCN-THROW-ROLE-' . uniqid(),
        ]);

        // The real revoke is RoleRewards' AdminRoleDeleting listener, which
        // destroy() fires strictly before parent::destroy(). That feature is
        // not always installed (or reads as off under the Cache mock below), and
        // then nothing throws and the destroy simply succeeds, so the test
        // throws from a listener of its own on the same event.
        $this->throwWhenRoleIsDeleting($roleId, 'simulated reward-revoke failure');

        Cache::shouldReceive('increment')
            ->withArgs(fn ($key) => $key === 'admin_perm_cache_version')
            ->once()
            ->andReturn(1);
        Cache::shouldReceive('add')->andReturn(true);
        Cache::shouldReceive('forget')->andReturn(true);
        Cache::shouldReceive('get')->andReturnUsing(fn ($key, $default = null) => $default);

        try {
            (new RoleControllerNew())->destroy($roleId);
            $this->fail('expected the simulated reward-revoke failure to propagate');
        } catch (\RuntimeException $e) {
            $this->assertSame('simulated reward-revoke failure', $e->getMessage());
        }

        Cache::shouldHaveReceived('increment')
            ->withArgs(fn ($key) => $key === 'admin_perm_cache_version')
            ->once();

        // parent::destroy() never ran: the throw happened in the revoke call
        // that precedes it in the try block.
        $this->assertNotNull(Role::find($roleId), 'the role must still exist — the throw happened before parent::destroy() ran');
    }
}
