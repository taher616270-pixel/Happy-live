<?php

namespace Modules\Vip\Tests\Feature\WithStore\Vip;

use App\Facades\CustomNotification;
use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\Admin;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Modules\Vip\Entities\OVip;
use Modules\Vip\Entities\UserVip;
use Modules\Vip\Helpers\VipCommon;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * With the store: a user pressing "use" never switches a product the admin turned off back on, and deleting a running VIP from the panel
 * (the route and the grid action) takes what the user wears of it off, so users.dress_N never points at an item that is gone.
 */
class VipUseAndDeleteWithStoreItemsTest extends RegressionTestCase
{
    use \Modules\Vip\Tests\Support\RegistersLegacyKinds;

    use ProvisionsAdminRbac;
    use \Modules\Vip\Tests\Support\RequiresTheStore;

    private User $holder;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::fake();
        CustomNotification::spy();
        DB::table('app_features')->update(['status' => 1]);
        Cache::flush();
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
        $this->holder = $this->makeUser(['coin_balance' => 0, 'type_user' => 0]);
        Sanctum::actingAs($this->holder);
    }

    /** a level with a frame (type 4): the ware the VIP grants, of the given get_type (1 = its own, 4 = a store product it points to) */
    private function levelWithFrame(int $getType = 1): OVip
    {
        // wares.level is a tiny integer: a free level between 100 and 250
        do {
            $level = random_int(100, 250);
        } while (DB::table('o_vips')->where('level', $level)->exists() || DB::table('wares')->where('level', $level)->exists());
        $ovip = OVip::create(['name' => 'QA-USE-' . uniqid(), 'level' => $level, 'price' => 100, 'expire' => 30, 'img' => 'qa/vip.png']);
        $priv = DB::table('vip_privileges')->insertGetId(['name' => 'qa-frame-' . uniqid(), 'type' => 4, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('vip_prev')->insert(['o_vip_id' => $ovip->id, 'o_vip_privilege_id' => $priv]);
        DB::table('wares')->insert(['name' => 'QA-FRAME-' . uniqid(), 'enable' => 1, 'get_type' => $getType, 'type' => 4, 'level' => $level, 'price' => 1, 'expire' => 30, 'num' => 0, 'is_active_for_vip' => 1, 'created_at' => now(), 'updated_at' => now()]);

        return $ovip;
    }

    private function runningVip(OVip $level): UserVip
    {
        VipCommon::createUserVip($level, $this->holder, 30, null, '', 1, 0, 100, 'buy-vip', null, 0);
        $uv = UserVip::where('user_id', $this->holder->id)->firstOrFail();
        $this->postJson('/api/vips/use', ['vip_id' => $uv->id, 'type' => 1])->assertOk();

        return $uv;
    }

    private function admin(): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId(['email' => 'qa-use-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'qa', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $roleSlug = 'qa-use-' . uniqid();
        $roleId = $this->adminRoleId($roleSlug, ['name' => $roleSlug]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $pid = DB::table('admin_permissions')->where('slug', 'edit-users')->value('id') ?: DB::table('admin_permissions')->insertGetId(['name' => 'edit-users', 'slug' => 'edit-users', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->updateOrInsert(['role_id' => $roleId, 'permission_id' => $pid], ['created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    public static function wareKinds(): array
    {
        return ['its own ware' => [1], 'a store product it points to' => [4]];
    }

    /** @dataProvider wareKinds */
    public function test_use_does_not_switch_a_product_the_admin_turned_off_back_on(int $getType): void
    {
        $level = $this->levelWithFrame($getType);
        DB::table('wares')->where('level', $level->level)->update(['enable' => 0, 'is_active_for_vip' => 0]);

        $this->runningVip($level);

        $this->assertSame(0, (int) DB::table('wares')->where('level', $level->level)->value('enable'), 'a user pressing use re-enabled an admin-disabled ware');
    }

    public function test_deleting_a_running_vip_from_the_panel_route_takes_its_frame_off(): void
    {
        $uv = $this->runningVip($this->levelWithFrame());
        $this->assertNotEmpty(DB::table('users')->where('id', $this->holder->id)->value('dress_1'), 'precondition: the frame is worn');

        $this->actingAs($this->admin(), 'admin')->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
            ->post('/admin/delete-user-vip/' . $uv->id)->assertStatus(302);

        $this->assertEmpty(DB::table('users')->where('id', $this->holder->id)->value('dress_1'), 'the worn frame column still points at the deleted VIP item');
        $this->assertSame(0, DB::table('packs')->where('vip_user_id', $uv->id)->whereNull('deleted_at')->count());
    }

    public function test_deleting_a_running_vip_from_the_grid_action_takes_its_frame_off(): void
    {
        $uv = $this->runningVip($this->levelWithFrame());
        $this->assertNotEmpty(DB::table('users')->where('id', $this->holder->id)->value('dress_1'), 'precondition: the frame is worn');

        (new \Modules\Vip\Admin\Actions\DeleteUserVipAction())->handle($uv, request());

        $this->assertEmpty(DB::table('users')->where('id', $this->holder->id)->value('dress_1'), 'the worn frame column still points at the deleted VIP item');
        $this->assertNull(UserVip::find($uv->id), 'the grant is deleted');
    }
}
