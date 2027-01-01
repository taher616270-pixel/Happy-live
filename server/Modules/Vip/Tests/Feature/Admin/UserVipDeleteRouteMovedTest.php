<?php

namespace Modules\Vip\Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Vip\Entities\UserVip;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * A8: POST /admin/delete-user-vip/{id} moved from UserController to the VIP feature's UserVipController with its behaviour
 * unchanged: the grant, ALL packs tied to it (whatever get_type), and the user's vip pointer moved to the next best grant.
 * (The grid action DeleteUserVipAction deletes only get_type = 1 packs: a different, older behaviour, left as it is.)
 */
class UserVipDeleteRouteMovedTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function employeeWith(array $slugs): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-a8-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA a8',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleSlug = 'qa-a8-' . uniqid();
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

    private function hit(Admin $actor, int $vipId)
    {
        return $this->actingAs($actor, 'admin')->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])->post('/admin/delete-user-vip/' . $vipId);
    }

    private function grant(User $u, int $level): UserVip
    {
        return UserVip::query()->create(['user_id' => $u->id, 'vip_id' => 1, 'level' => $level, 'expire' => 0, 'qty' => 1, 'total' => 0, 'is_used' => 0]);
    }

    private function pack(User $u, UserVip $vip, int $getType): int
    {
        return (int) DB::table('packs')->insertGetId(['user_id' => $u->id, 'vip_user_id' => $vip->id, 'get_type' => $getType, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_the_route_belongs_to_the_vip_feature_controller(): void
    {
        $route = app('router')->getRoutes()->match(\Illuminate\Http\Request::create('/admin/delete-user-vip/1', 'POST'));

        $this->assertSame(\Modules\Vip\Http\Controllers\web\UserVipController::class . '@deleteUserVip', ltrim($route->getActionName(), '\\'));
    }

    public function test_it_removes_the_grant_every_pack_tied_to_it_and_repoints_the_users_vip(): void
    {
        // the packs are the store's bag (Mall answers the VipBag port): without it the grant goes and there is no pack to discard
        $store = \Nwidart\Modules\Facades\Module::has('Mall') && \Nwidart\Modules\Facades\Module::isEnabled('Mall');
        $u = User::factory()->create();
        $low = $this->grant($u, 1);
        $high = $this->grant($u, 3);
        $u->forceFill(['vip' => $high->id])->save();
        $mine = [$this->pack($u, $high, 1), $this->pack($u, $high, 2)];
        $kept = $this->pack($u, $low, 1);

        $this->hit($this->employeeWith(['edit-users']), $high->id)->assertStatus(302);

        $this->assertNull(UserVip::query()->find($high->id), 'the grant is soft-deleted');
        if ($store) {
            $this->assertSame(0, DB::table('packs')->whereIn('id', $mine)->whereNull('deleted_at')->count(), 'all of its packs, whatever get_type');
        }
        $this->assertSame(1, DB::table('packs')->where('id', $kept)->whereNull('deleted_at')->count(), "another grant's pack stays");
        $this->assertSame($low->id, (int) User::query()->find($u->id)->vip, 'the pointer moves to the best remaining grant');
    }

    /** @return array<string,array{0:list<int>}> the order the remaining grants were created in (by level): the pointer must follow the LEVEL, not the id */
    public static function remainingOrders(): array
    {
        return ['lower level first' => [[1, 2]], 'higher level first' => [[2, 1]]];
    }

    /** @dataProvider remainingOrders */
    public function test_the_pointer_goes_to_the_highest_remaining_level_whatever_the_creation_order(array $levels): void
    {
        $u = User::factory()->create();
        $remaining = [];
        foreach ($levels as $level) {
            $remaining[$level] = $this->grant($u, $level);
        }
        $deleted = $this->grant($u, 3);
        $u->forceFill(['vip' => $deleted->id])->save();

        $this->hit($this->employeeWith(['edit-users']), $deleted->id)->assertStatus(302);

        $this->assertSame($remaining[2]->id, (int) User::query()->find($u->id)->vip);
    }

    public function test_a_grant_for_something_else_changes_nothing(): void
    {
        $u = User::factory()->create();
        $vip = $this->grant($u, 2);

        $this->hit($this->employeeWith(['edit-wares-vips']), $vip->id)->assertStatus(403);

        $this->assertNotNull(UserVip::query()->find($vip->id));
    }
}
