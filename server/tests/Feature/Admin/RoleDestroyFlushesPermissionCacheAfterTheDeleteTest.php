<?php

namespace Tests\Feature\Admin;

use App\Admin\Controllers\RoleControllerNew;
use App\Models\Admin;
use App\Models\Role;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * RoleControllerNew::destroy()
 * called Admin::flushAllCachedPermissions() BEFORE
 * UserRoleRewardHelper::revokeRewardsFromAllUsersForRole() / parent::destroy()
 * had run. destroy() opens no transaction of its own, so
 * flushAllCachedPermissions()'s own DB::afterCommit() fires immediately - the
 * cache version bumps while the role row (and its permission grants) are
 * still there. A request that reads permissions in that window recomputes
 * them from the still-present role and caches that STALE set under the new
 * version key for the full PERMISSION_CACHE_TTL (3600s): exactly the failure
 * mode HasPermissions::PERMISSION_CACHE_TTL's docblock says the TTL only
 * bounds, not prevents - line 396 of this same controller already gets this
 * right (flush after sync()); line 453 did not.
 *
 * Proven by pinning a read to the instant the version bump happens (the
 * actual cache-invalidation trigger) rather than by racing real concurrent
 * requests, which would be nondeterministic.
 */
class RoleDestroyFlushesPermissionCacheAfterTheDeleteTest extends TestCase
{
    use ProvisionsAdminRbac;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the real MySQL test DB');
        }

        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $this->loginAsSuperAdmin();
    }

    private function loginAsSuperAdmin(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-role-destroy-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA-ROLE-DESTROY',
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

    public function test_the_role_row_is_already_gone_when_the_cache_version_bumps(): void
    {
        $roleId = $this->adminRoleId('qa-destroy-role-' . uniqid(), [
            'name' => 'QA-DESTROY-ROLE-' . uniqid(),
        ]);
        $roleStillPresentAtFlushTime = null;

        Cache::shouldReceive('increment')
            ->withArgs(fn ($key) => $key === 'admin_perm_cache_version')
            ->once()
            ->andReturnUsing(function () use (&$roleStillPresentAtFlushTime, $roleId) {
                $roleStillPresentAtFlushTime = Role::find($roleId) !== null;

                return 1;
            });

        // the panel's fragment cache bumps its epoch on every model delete (PanelFragmentCache::bump)
        Cache::shouldReceive('forever')->andReturn(true);
        Cache::shouldReceive('add')->andReturn(true);
        Cache::shouldReceive('forget')->andReturn(true);
        Cache::shouldReceive('get')->andReturnUsing(fn ($key, $default = null) => $default);

        (new RoleControllerNew())->destroy($roleId);

        $this->assertNotNull($roleStillPresentAtFlushTime, 'flushAllCachedPermissions was expected to run exactly once');
        $this->assertFalse(
            $roleStillPresentAtFlushTime,
            'the role row must already be deleted by the time the permission cache is flushed, '
            . 'otherwise a concurrent read in that window re-caches the still-there permissions for a full hour'
        );
    }
}
