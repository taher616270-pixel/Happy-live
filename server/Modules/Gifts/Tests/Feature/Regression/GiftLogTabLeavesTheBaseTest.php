<?php

namespace Modules\Gifts\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Admin\Support\ProfileTabs;
use App\Models\Admin;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * B8/GX1 (#1228, base side): the gift-log tab of the admin user profile is no longer drawn by the base. The gifts feature
 * registers it through ProfileTabs; without it the profile simply has no gifts tab (and no gift query runs).
 */
class GiftLogTabLeavesTheBaseTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ProfileTabs::flush();
    }

    protected function tearDown(): void
    {
        ProfileTabs::flush();
        parent::tearDown();
    }

    private function admin(): Admin
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-gl-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-GL',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('qa-gl-role-' . uniqid(), ['name' => 'QA GL Role']);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['browse-users', 'show-users'] as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        }

        return Admin::find($adminId);
    }

    public function test_the_base_no_longer_owns_the_gift_log_key_nor_names_the_gift_tab_in_the_controller_or_view(): void
    {
        $this->assertNotContains('gift-log', ProfileTabs::BASE_KEYS);
        $this->assertNotContains('gift-log', ProfileTabs::BASE_KEYS_BY_SURFACE[ProfileTabs::SURFACE_PROFILE]);
        $controller = file_get_contents(base_path('app/Admin/Controllers/UserController.php'));
        $view = file_get_contents(base_path('resources/views/user_profile.blade.php'));
        foreach (['ProfileGiftTab', "'gift-log'", 'giftSLogs', 'totalGiftCoins'] as $name) {
            $this->assertStringNotContainsString($name, $controller, "UserController still has {$name}");
        }
        foreach (['giftSLogs', 'id="gift-log-tab"', 'data-target="gift-log-tab"', 'ProfileGiftTab'] as $name) {
            $this->assertStringNotContainsString($name, $view, "user_profile still has {$name}");
        }
    }

    public function test_without_the_gifts_feature_the_profile_has_no_gifts_tab_and_even_the_old_url_opens_fine(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $user = $this->makeUser();

        foreach (['', '?tab=gift-log', '?tab=gift-log&gift_type=sender'] as $q) {
            $html = $this->get('/admin/users/' . $user->id . $q)->assertOk()->getContent();
            $this->assertStringNotContainsString('href="?tab=gift-log"', $html, "no gifts tab {$q}");
            $this->assertStringNotContainsString('Undefined variable', $html);
        }
    }

    public function test_with_the_gifts_feature_registering_gift_log_the_tab_is_one_button_and_its_body_only_when_active(): void
    {
        ProfileTabs::register('gift-log', 'gifts', 'gifts', fn (User $u, Request $r) => '<p class="qa-gift-body">gifts of ' . $u->id . '</p>', null, 100, null, 'charge');
        $this->actingAs($this->admin(), 'admin');
        $user = $this->makeUser();

        $html = $this->get('/admin/users/' . $user->id)->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'href="?tab=gift-log"'), 'one tab button, the same link the base tab had');
        $this->assertStringNotContainsString('qa-gift-body', $html, 'inactive: no body');

        $html = $this->get('/admin/users/' . $user->id . '?tab=gift-log')->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'qa-gift-body'));
        $this->assertSame(1, substr_count($html, 'id="gift-log-tab"'), 'one panel');
    }
}
