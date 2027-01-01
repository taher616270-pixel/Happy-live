<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Install;

use App\Models\Admin;
use App\Models\User;
use App\Support\UserPayload;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\Vip\Helpers\VipCommon;
use Modules\Vip\Support\Privileges\PrivilegeKinds;
use Modules\Vip\Tests\Support\RegistersLegacyKinds;
use Nwidart\Modules\Facades\Module;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The owner (11-05): "if the store is removed, the VIP works, and it has the VIP icon only". On a server with neither the store (mall) nor the wallet:
 * the privilege list is the icon alone, the level form opens and a level is created (it asks for no privilege), the admin gifts it, the user's answer
 * carries the level's icon, and nothing fails. Runs only where the store is not installed.
 */
final class VipWithoutStoreTest extends RegressionTestCase
{
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['Mall', 'Wallet'] as $module) {
            if (Module::has($module) && Module::isEnabled($module)) {
                $this->markTestSkipped("{$module} is installed: this test judges the VIP without it");
            }
        }
        RegistersLegacyKinds::forgetKinds();
        Queue::fake();
    }

    public function test_the_icon_only_list_a_level_without_a_privilege_the_gift_and_the_icon_in_the_users_answer(): void
    {
        $this->assertSame([PrivilegeKinds::ICON], PrivilegeKinds::types(), 'no store, no other feature: the icon alone');
        $this->assertSame([], PrivilegeKinds::selectable());

        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-vip-nostore-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-NOSTORE', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $admin = Admin::findOrFail($adminId);
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);

        $this->actingAs($admin, 'admin')->get('/admin/ovip')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'admin')->get('/admin/ovip/create')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'admin')
            ->post('/admin/ovip', ['level' => $lv = random_int(600, 900), 'name' => 'qa-no-store', 'expire' => 30, 'price' => '100', 'chat_pin_limit' => 0], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertJson(['status' => true]);
        $level = \Modules\Vip\Entities\OVip::query()->where('name', 'qa-no-store')->firstOrFail();

        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'admin')->get('/admin/ovip')->assertOk();
        $this->actingAs($admin, 'admin')->get("/admin/ovip-gift/{$level->id}")->assertStatus(200);

        // the admin gifts it (the dedicate action's own call)
        $user = $this->makeUser(['coin_balance' => 0, 'type_user' => 0]);
        $granted = VipCommon::createUserVip($level, $user, 30, $adminId, '', 1, 0, 0, 'admin-dedicate', sendNotification: 0);
        $this->assertNotFalse($granted);
        $this->assertSame(1, DB::table('users_vips')->where('user_id', $user->id)->count());

        // he puts it on (the VIP's own activation, no product to wear)
        VipCommon::handleVipActivation(\Modules\Vip\Entities\UserVip::query()->where('user_id', $user->id)->firstOrFail());

        // the user's own answer (my data) and the profile carry the level's icon; the privilege flags are false, no error
        $user = User::query()->findOrFail($user->id);
        $mine = UserPayload::extras(null, 'my_data', $user);
        $this->assertSame((int) $level->level, (int) ($mine['vip']['level'] ?? 0));
        $this->assertArrayHasKey('img_old', $mine['vip']);
        $this->assertFalse($mine['country_hidden'] ?? false);
    }

    public function test_the_app_settings_page_and_the_list_of_levels_answer_with_no_privilege(): void
    {
        Queue::fake();
        \Illuminate\Support\Facades\Http::fake();
        \Illuminate\Support\Facades\Cache::flush();
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class]);
        DB::table('app_features')->update(['status' => 1]);
        \Laravel\Sanctum\Sanctum::actingAs($this->makeUser(['coin_balance' => 0, 'type_user' => 0]));

        $this->getJson('/api/vips/settings')->assertOk();
        $this->getJson('/api/vips/list')->assertOk();
        $this->getJson('/api/vips/user/list')->assertOk();
    }
}
