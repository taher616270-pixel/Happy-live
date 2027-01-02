<?php

namespace Modules\Family\Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * POST /admin/users/{id}/kick-family now lives in the families feature (Modules\Family UserFamilyKickController); same URL,
 * route name and gate as when UserController held it: the users screen's own grant or the platform administrator.
 * Real rows: users, families, family_user.
 */
class UserFamilyKickControllerTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('needs the MySQL schema');
        }
        Cache::flush();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
    }

    private function employeeWith(array $slugs): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-kick-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA kick',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleSlug = 'qa-kick-' . uniqid();
        $roleId = $this->adminRoleId($roleSlug, ['name' => $roleSlug]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($slugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->updateOrInsert(['role_id' => $roleId, 'permission_id' => $permissionId], ['created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    private function user(?int $familyId = null): int
    {
        return (int) DB::table('users')->insertGetId([
            'name' => 'QA-kick', 'uid' => (string) random_int(10000000, 99999999), 'family_id' => $familyId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return array{0:int,1:int,2:int} family id, owner user id, member user id (both with a family_user row) */
    private function family(): array
    {
        $owner = $this->user();
        $familyId = (int) DB::table('families')->insertGetId(['name' => 'QA-KICK-FAM', 'user_id' => $owner, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $member = $this->user($familyId);
        foreach ([$owner, $member] as $u) {
            DB::table('family_user')->insert(['user_id' => $u, 'family_id' => $familyId, 'user_type' => 0, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('users')->where('id', $owner)->update(['family_id' => $familyId]);

        return [$familyId, $owner, $member];
    }

    private function kick(Admin $actor, int $userId)
    {
        return $this->actingAs($actor, 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])->post("/admin/users/{$userId}/kick-family");
    }

    public function test_the_route_is_served_by_the_families_feature_under_its_old_name(): void
    {
        $route = app('router')->getRoutes()->getByName('users.kick-family');

        $this->assertNotNull($route);
        $this->assertSame('admin/users/{id}/kick-family', $route->uri());
        $this->assertSame(\Modules\Family\Http\Controllers\web\UserFamilyKickController::class . '@kickFamily', $route->getActionName());
    }

    public function test_an_unrelated_grant_gets_403_and_the_member_stays_in_the_family(): void
    {
        [$familyId, , $member] = $this->family();

        $this->kick($this->employeeWith(['edit-users']), $member)->assertStatus(403);

        $this->assertSame($familyId, (int) DB::table('users')->where('id', $member)->value('family_id'));
        $this->assertSame(1, DB::table('family_user')->where('user_id', $member)->count());
    }

    public function test_the_users_screen_grant_kicks_only_that_member(): void
    {
        [$familyId, $owner, $member] = $this->family();

        $this->kick($this->employeeWith(['kick-family-switch-users']), $member)->assertOk()->assertJson(['status' => true]);

        $this->assertNull(DB::table('users')->where('id', $member)->value('family_id'));
        $this->assertSame(0, DB::table('family_user')->where('user_id', $member)->count());
        $this->assertSame($familyId, (int) DB::table('users')->where('id', $owner)->value('family_id'));
        $this->assertSame(1, DB::table('family_user')->where('user_id', $owner)->count());
    }

    public function test_the_platform_administrator_may_kick(): void
    {
        [, , $member] = $this->family();

        $this->kick($this->employeeWith(['*']), $member)->assertOk();

        $this->assertNull(DB::table('users')->where('id', $member)->value('family_id'));
    }

    public function test_the_owner_of_a_family_is_refused_with_422_and_keeps_the_family(): void
    {
        [$familyId, $owner] = $this->family();

        $this->kick($this->employeeWith(['kick-family-switch-users']), $owner)->assertStatus(422)->assertJson(['status' => false]);

        $this->assertSame($familyId, (int) DB::table('users')->where('id', $owner)->value('family_id'));
        $this->assertSame(1, DB::table('family_user')->where('user_id', $owner)->count());
    }
}
