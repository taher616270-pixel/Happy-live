<?php

namespace Modules\AgencyApp\Tests\Feature\Admin;

use App\Events\Admin\AdminRoleDeleting;
use App\Events\Admin\AdminUserDeleting;
use Modules\AgencyApp\Entities\Agency;
use App\Models\Role;
use Encore\Admin\Auth\Database\Administrator as AdminAccount;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Badge\Entities\Badge;
use Modules\Badge\Entities\UserBadge;
use App\Admin\Actions\DeleteRole;
use App\Admin\Actions\DeleteUser;
use Modules\AgencyApp\Entities\UserHistoryReward;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * wave5 94a: DeleteUser and DeleteRole no longer name the rewards helper or the Agency model. They announce the delete
 * (AdminUserDeleting / AdminRoleDeleting, synchronously, before the row goes) and the features that hold rows about the
 * account or the role clean them in their own listeners. What a user sees is unchanged; the base no longer needs the
 * features to delete an account or a role.
 */
class AdminDeletingEventsTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the real MySQL test DB');
        }
    }

    /** @return array{role: Role, adminId: int, appUserId: int, historyId: int, agencyId: int} a dashboard account holding a custom role that granted an app user a badge, and owning an agency */
    private function holder(): array
    {
        $role = Role::findOrFail($this->adminRoleId('qa-94a-role-' . uniqid(), ['name' => 'QA-94A-ROLE']));

        $appUserId = (int) DB::table('users')->insertGetId([
            'name' => 'qa-94a-u-' . uniqid(), 'uid' => random_int(10000000, 99999999), 'is_super_admin' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $adminId = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-94a-holder-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-94A-HOLDER', 'type' => 'employee',
            'app_id' => $appUserId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $role->id, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);

        $badgeId = (int) DB::table('badges')->insertGetId([
            'name' => 'qa-94a-badge', 'type' => 'role', 'priority' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $history = UserHistoryReward::create([
            'user_id' => $appUserId, 'sub_type' => 'roles', 'receive_type' => "Role:{$role->id}",
            'rewardable_id' => $badgeId, 'rewardable_type' => Badge::class, 'extra' => ['expire' => 0],
        ]);
        UserBadge::create(['user_id' => $appUserId, 'badge_id' => $badgeId, 'expire' => 0, 'receive_type' => "Role:{$role->id}"]);

        $agencyId = (int) DB::table('agencies')->insertGetId(['type' => 1, 'owner_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);

        return ['role' => $role, 'adminId' => $adminId, 'appUserId' => $appUserId, 'historyId' => (int) $history->id, 'agencyId' => $agencyId];
    }

    public function test_deleting_a_role_announces_it_before_the_row_goes_and_the_rewards_are_taken_back(): void
    {
        $h = $this->holder();
        $seen = null;
        Event::listen(AdminRoleDeleting::class, function (AdminRoleDeleting $e) use (&$seen) {
            $seen = ['id' => $e->roleId, 'slug' => $e->slug, 'rowStillThere' => DB::table('admin_roles')->where('id', $e->roleId)->exists()];
        });

        (new DeleteRole())->handle($h['role']);

        $this->assertSame(['id' => (int) $h['role']->id, 'slug' => $h['role']->slug, 'rowStillThere' => true], $seen);
        $this->assertNull(UserHistoryReward::find($h['historyId']), 'the RoleRewards listener took the reward back');
        $this->assertDatabaseMissing('admin_roles', ['id' => $h['role']->id]);
    }

    public function test_deleting_an_account_announces_it_with_its_roles_before_the_row_goes_and_cleans_rewards_and_agency(): void
    {
        $h = $this->holder();
        $seen = null;
        Event::listen(AdminUserDeleting::class, function (AdminUserDeleting $e) use (&$seen) {
            $seen = ['id' => $e->adminUserId, 'roles' => $e->roles, 'rowStillThere' => DB::table('admin_users')->where('id', $e->adminUserId)->exists()];
        });

        (new DeleteUser())->handle(AdminAccount::findOrFail($h['adminId']));

        $this->assertSame(['id' => $h['adminId'], 'roles' => [['id' => (int) $h['role']->id, 'slug' => $h['role']->slug]], 'rowStillThere' => true], $seen);
        $this->assertNull(UserHistoryReward::find($h['historyId']), 'the RoleRewards listener took the reward back');
        $this->assertNull(Agency::find($h['agencyId']), 'the AgencyApp listener deleted the owned agency');
        $this->assertDatabaseMissing('admin_users', ['id' => $h['adminId']]);
    }

    public function test_without_the_features_listening_the_delete_still_goes_through_and_nothing_is_revoked(): void
    {
        $h = $this->holder();
        Event::forget(AdminUserDeleting::class);
        Event::forget(AdminRoleDeleting::class);

        (new DeleteUser())->handle(AdminAccount::findOrFail($h['adminId']));
        (new DeleteRole())->handle($h['role']);

        $this->assertDatabaseMissing('admin_users', ['id' => $h['adminId']]);
        $this->assertDatabaseMissing('admin_roles', ['id' => $h['role']->id]);
        $this->assertNotNull(UserHistoryReward::find($h['historyId']), 'no RoleRewards listener, so nobody took the reward back');
        $this->assertNotNull(Agency::find($h['agencyId']), 'no AgencyApp listener, so the agency stays');
    }
}
