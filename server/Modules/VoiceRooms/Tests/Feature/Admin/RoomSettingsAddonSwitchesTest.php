<?php

namespace Modules\VoiceRooms\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\VoiceRooms\Admin\Controllers\RoomSettingsController;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Owner 12-01: Charisma and the special message are part of the rooms. The Add-ons tab of the room settings holds one switch for each; it flips
 * the add-on's own app switch (the app_features row), only while the add-on is installed, and never touches the add-on's data.
 */
class RoomSettingsAddonSwitchesTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private ?string $disabledBefore = null;

    protected function tearDown(): void
    {
        if ($this->disabledBefore !== null) {
            if ($this->disabledBefore === '') {
                unset($_SERVER['FEATURES_DISABLED']);
            } else {
                $_SERVER['FEATURES_DISABLED'] = $this->disabledBefore;
            }
        }
        parent::tearDown();
    }

    private function platformAdmin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'addons_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'addons',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']),
            'user_id' => $id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Admin::findOrFail($id);
    }

    private function adminWith(array $permissionSlugs): Admin
    {
        $tag = 'addons-perm-' . uniqid();
        $id = DB::table('admin_users')->insertGetId([
            'email' => $tag, 'password' => bcrypt('x'), 'name' => $tag, 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId($tag, ['name' => $tag]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($permissionSlugs as $slug) {
            $pid = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $pid, 'created_at' => now(), 'updated_at' => now()]);
        }

        return Admin::findOrFail($id);
    }

    private function postAddonsAs(Admin $admin, array $data)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($admin, 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
            ->post('/admin/room-settings/addons', $data + ['_token' => csrf_token()]);
    }

    private function postAddons(array $data)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($this->platformAdmin(), 'admin')->post('/admin/room-settings/addons', $data + ['_token' => csrf_token()]);
    }

    private function switchStatus(string $switch): ?int
    {
        $v = DB::table('app_features')->where('slug', $switch)->value('status');

        return $v === null ? null : (int) $v;
    }

    private function ensureRows(int $status): void
    {
        foreach (['charizma', 'special_message'] as $slug) {
            if (DB::table('app_features')->where('slug', $slug)->exists()) {
                DB::table('app_features')->where('slug', $slug)->update(['status' => $status]);
            } else {
                DB::table('app_features')->insert(['slug' => $slug, 'name' => $slug, 'name_ar' => $slug, 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function test_on_off_on_flips_the_app_switch_of_each_addon(): void
    {
        $this->ensureRows(1);

        $this->postAddons(['addon_charizma' => '0', 'addon_special_message' => '1']);
        $this->assertSame(0, $this->switchStatus('charizma'));
        $this->assertSame(1, $this->switchStatus('special_message'));

        $this->postAddons(['addon_charizma' => '1', 'addon_special_message' => '0']);
        $this->assertSame(1, $this->switchStatus('charizma'));
        $this->assertSame(0, $this->switchStatus('special_message'));

        $this->postAddons(['addon_charizma' => '0']);
        $this->postAddons(['addon_charizma' => '1']);
        $this->assertSame(1, $this->switchStatus('charizma'));
    }

    public function test_turning_charisma_off_leaves_its_data_alone(): void
    {
        $this->ensureRows(1);
        $before = DB::table('charisma_levels')->count();

        $this->postAddons(['addon_charizma' => '0']);

        $this->assertSame(0, $this->switchStatus('charizma'));
        $this->assertSame($before, DB::table('charisma_levels')->count());
    }

    public function test_the_tab_lists_only_the_installed_addons(): void
    {
        $this->ensureRows(1);
        $this->assertSame(['charizma', 'special_message'], array_keys(RoomSettingsController::addonSwitches()));

        $this->disabledBefore = (string) ($_SERVER['FEATURES_DISABLED'] ?? '');
        $_SERVER['FEATURES_DISABLED'] = 'charizma';

        $this->assertSame(['special_message'], array_keys(RoomSettingsController::addonSwitches()));
    }

    public function test_an_addon_that_is_not_installed_cannot_be_flipped_by_a_post(): void
    {
        $this->ensureRows(1);
        $this->disabledBefore = (string) ($_SERVER['FEATURES_DISABLED'] ?? '');
        $_SERVER['FEATURES_DISABLED'] = 'charizma';

        $this->postAddons(['addon_charizma' => '0']);

        $this->assertSame(1, $this->switchStatus('charizma'));
    }

    public function test_an_account_without_the_room_settings_permission_cannot_flip_a_switch(): void
    {
        $this->ensureRows(1);

        $this->postAddonsAs($this->adminWith(['browse-users']), ['addon_charizma' => '0', 'addon_special_message' => '0'])->assertStatus(403);

        $this->assertSame(1, $this->switchStatus('charizma'));
        $this->assertSame(1, $this->switchStatus('special_message'));
    }

    public function test_an_account_with_the_edit_permission_can(): void
    {
        $this->ensureRows(1);

        $this->postAddonsAs($this->adminWith(['edit-room-settings']), ['addon_charizma' => '0']);

        $this->assertSame(0, $this->switchStatus('charizma'));
    }

    public function test_the_controller_itself_refuses_an_account_without_the_edit_permission(): void
    {
        // called straight, past the panel's route middleware (which also answers 403), so the check inside saveAddons is what is tested
        $this->ensureRows(1);
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->adminWith(['browse-users']), 'admin');
        view()->share('errors', new \Illuminate\Support\ViewErrorBag()); // the session middleware the panel's denial page draws with
        $request = \Illuminate\Http\Request::create('/admin/room-settings/addons', 'POST', ['addon_charizma' => '0']);
        $request->headers->set('X-Requested-With', 'XMLHttpRequest');

        try {
            app(RoomSettingsController::class)->saveAddons($request);
            $this->fail('an account without edit-room-settings flipped a switch');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        } catch (\Illuminate\Http\Exceptions\HttpResponseException) {
            // the panel's denial page (Permission::error through Pjax) is thrown as a response
            $this->addToAssertionCount(1);
        }

        $this->assertSame(1, $this->switchStatus('charizma'));
    }
}
