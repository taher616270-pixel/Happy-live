<?php

namespace Modules\Vip\Tests\Feature\Admin;

use App\Facades\CustomNotification;
use App\Models\Admin;
use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\Vip\Entities\OVip;
use Modules\Vip\Entities\UserVip;
use Modules\Vip\Helpers\VipCommon;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Feature\Regression\RegressionTestCase;

/** The panel's VIP guards: an admin without the full grant gifts at most 30 days, the delete route answers 404 for an id that is not there and is all-or-nothing. */
class VipAdminGuardsTest extends RegressionTestCase
{
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::fake();
        CustomNotification::spy();
        DB::table('app_features')->update(['status' => 1]);
        Cache::flush();
    }

    protected function tearDown(): void
    {
        FeatureCalls::flush();
        parent::tearDown();
    }

    private function employeeWith(array $slugs): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId(['email' => 'qa-vag-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'qa', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $roleSlug = 'qa-vag-' . uniqid();
        $roleId = $this->adminRoleId($roleSlug, ['name' => $roleSlug]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($slugs as $slug) {
            $pid = DB::table('admin_permissions')->where('slug', $slug)->value('id') ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->updateOrInsert(['role_id' => $roleId, 'permission_id' => $pid], ['created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    private function oVip(): OVip
    {
        return OVip::create(['name' => 'QA-ADM-' . uniqid(), 'level' => ((int) DB::table('o_vips')->max('level')) + 1, 'price' => 100, 'expire' => 30, 'img' => 'qa/vip.png']);
    }

    private function dedicate(Admin $admin, int $vipId, $days, User $target): void
    {
        $this->actingAs($admin, 'admin');
        (new \Modules\Vip\Admin\Actions\VipDedicateAction($vipId))->handle(
            \Illuminate\Http\Request::create('/', 'POST', ['id' => $vipId, 'days' => $days, 'user_uid' => (string) $target->uid])
        );
    }

    private function deleteRoute(Admin $admin, int $id)
    {
        return $this->actingAs($admin, 'admin')->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])->post('/admin/delete-user-vip/' . $id);
    }

    public function test_an_admin_without_the_full_grant_gifts_at_most_thirty_days(): void
    {
        $vip = $this->oVip();
        $target = $this->makeUser(['coin_balance' => 0, 'type_user' => 0]);
        $admin = $this->employeeWith(['gift-switch-gift-VIP']);

        $this->dedicate($admin, $vip->id, 60, $target);
        $this->assertSame(0, UserVip::where('user_id', $target->id)->count(), 'a limited admin granted 60 days in one go');

        $this->dedicate($admin, $vip->id, 30, $target);
        $this->assertSame(1, UserVip::where('user_id', $target->id)->count(), 'the 30 day grant works');
    }

    public function test_a_delete_of_an_id_that_is_not_there_is_a_404_not_a_500(): void
    {
        $this->deleteRoute($this->employeeWith(['edit-users']), 99999999)->assertStatus(404);
    }

    public function test_a_delete_that_fails_half_way_deletes_nothing(): void
    {
        $vip = $this->oVip();
        $holder = $this->makeUser(['coin_balance' => 0, 'type_user' => 0]);
        VipCommon::createUserVip($vip, $holder, 30, null, '', 1, 0, 0, 'buy-vip', null, 0);
        $uv = UserVip::where('user_id', $holder->id)->firstOrFail();
        DB::table('users_vips')->where('id', $uv->id)->update(['is_used' => 1, 'using' => 1, 'expire' => time() + 1000]);
        // the bag fails (where the store answers the call, its answer is swapped for one that dies)
        FeatureCalls::register('vip_bag.discard_all', FeatureCalls::registered()['vip_bag.discard_all'] ?? 'qa', function () {
            throw new \DomainException('the bag died');
        });

        $this->withoutExceptionHandling();
        $thrown = false;
        try {
            $this->deleteRoute($this->employeeWith(['edit-users']), $uv->id);
        } catch (\DomainException $e) {
            $thrown = true;
        }

        $this->assertTrue($thrown, 'the failure was swallowed');
        $row = DB::table('users_vips')->where('id', $uv->id)->first();
        $this->assertNull($row->deleted_at ?? null, 'the grant was deleted although its items were not');
        $this->assertSame(1, (int) $row->is_used, 'the grant was switched off although the delete failed');
    }
}
