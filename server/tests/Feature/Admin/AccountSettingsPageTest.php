<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Services\SettingsService;
use App\Support\Account\DeletedAccount;
use Database\Seeders\AdminMenuRebuildSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Account Settings (Settings > Account Settings): the restore period and the deletion reasons live there; the deleted accounts list is a
 * list and nothing else, and the old reasons tab URL lands on the new page.
 */
class AccountSettingsPageTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
    }

    private function administrator(): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-acc-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    public function test_the_page_has_its_two_tabs_always_and_each_opens_its_own_card(): void
    {
        $admin = $this->administrator();

        $first = $this->actingAs($admin, 'admin')->get('/admin/account-settings')->assertOk()->getContent();
        $this->assertStringContainsString('role="tablist"', $first, 'the strip is there with no feature installed');
        $this->assertStringContainsString('?tab=reasons', $first);
        $this->assertStringContainsString('account-settings/restore-period', $first, 'the first tab opens by default');
        $this->assertStringNotContainsString('delete-accounts/create', $first);

        $reasons = $this->actingAs($admin, 'admin')->get('/admin/account-settings?tab=reasons')->assertOk()->getContent();
        $this->assertStringContainsString(__('Deletion reasons'), $reasons);
        $this->assertStringContainsString('delete-accounts/create', $reasons, 'the reasons keep their own add / edit routes');
        $this->assertStringNotContainsString('account-settings/restore-period', $reasons);

        $list = $this->actingAs($admin, 'admin')->get('/admin/trashed-users')->assertOk()->getContent();
        $this->assertStringNotContainsString('restore-period', $list);
        $this->assertStringNotContainsString(__('Restore period'), $list);
        $this->assertStringNotContainsString('pnl-pills', $list);
    }

    public function test_a_feature_adds_a_tab_and_the_strip_opens_it(): void
    {
        view()->addNamespace('qatabs', base_path('tests/Fixtures/views'));
        \App\Admin\Support\PanelSlots::register('account_settings.tab', 'qa', 'qa-feature', [
            'label' => 'QA country settings', 'icon' => 'fa-globe', 'view' => 'qatabs::qa-account-tab', 'view_data' => ['note' => 'fake feature tab'], 'order' => 10,
        ]);
        \App\Admin\Support\PanelSlots::register('account_settings.tab', 'qa-hidden', 'qa-feature', [
            'label' => 'QA hidden tab', 'view' => 'qatabs::qa-account-tab', 'view_data' => ['note' => 'never'], 'permission' => 'qa.nobody', 'visible' => fn () => false,
        ]);
        try {
            $admin = $this->administrator();

            $base = $this->actingAs($admin, 'admin')->get('/admin/account-settings')->assertOk()->getContent();
            $this->assertStringContainsString('pnl-tabs', $base);
            $this->assertStringContainsString('QA country settings', $base);
            $this->assertStringContainsString('?tab=qa', $base);
            $this->assertStringNotContainsString('QA hidden tab', $base);
            $this->assertStringContainsString('account-settings/restore-period', $base, 'the base tab is the one open by default');
            $this->assertStringNotContainsString('qa-tab-body', $base);

            $feature = $this->actingAs($admin, 'admin')->get('/admin/account-settings?tab=qa')->assertOk()->getContent();
            $this->assertStringContainsString('fake feature tab', $feature);
            $this->assertStringNotContainsString('account-settings/restore-period', $feature);
            $this->assertStringNotContainsString('delete-accounts/create', $feature);

            $unknown = $this->actingAs($admin, 'admin')->get('/admin/account-settings?tab=nothing')->assertOk()->getContent();
            $this->assertStringContainsString('account-settings/restore-period', $unknown);
        } finally {
            \App\Admin\Support\PanelSlots::forget('account_settings.tab', 'qa');
            \App\Admin\Support\PanelSlots::forget('account_settings.tab', 'qa-hidden');
        }
    }

    public function test_the_reasons_list_is_the_reason_and_its_actions_and_the_image_column_only_when_a_reason_has_one(): void
    {
        $admin = $this->administrator();
        DB::table('delete_accounts')->insert(['title' => 'QA reason no picture', 'created_at' => now(), 'updated_at' => now()]);
        $page = $this->actingAs($admin, 'admin')->get('/admin/account-settings?tab=reasons')->assertOk()->getContent();
        $this->assertStringContainsString('QA reason no picture', $page);
        $this->assertStringNotContainsString('column-image', $page);
        $this->assertStringNotContainsString('<th class="column-id"', $page);

        DB::table('delete_accounts')->insert(['title' => 'QA reason with picture', 'image' => 'images/qa.png', 'created_at' => now(), 'updated_at' => now()]);
        $with = $this->actingAs($admin, 'admin')->get('/admin/account-settings?tab=reasons')->assertOk()->getContent();
        $this->assertStringContainsString('column-image', $with);
    }

    private function withPermissionTab(): void
    {
        view()->addNamespace('qatabs', base_path('tests/Fixtures/views'));
        \App\Admin\Support\PanelSlots::register('account_settings.tab', 'qa-perm', 'qa-feature', [
            'label' => 'QA gated tab', 'view' => 'qatabs::qa-account-tab', 'view_data' => ['note' => 'gated body'], 'permission' => 'qa.gated-tab',
        ]);
    }

    public function test_a_tab_with_a_permission_is_hidden_and_never_opened_for_an_admin_without_it(): void
    {
        $this->withPermissionTab();
        try {
            $employee = $this->employeeWithout();
            $strip = $this->actingAs($employee, 'admin')->get('/admin/account-settings')->assertOk()->getContent();
            $this->assertStringNotContainsString('QA gated tab', $strip);
            $body = $this->actingAs($employee, 'admin')->get('/admin/account-settings?tab=qa-perm')->assertOk()->getContent();
            $this->assertStringNotContainsString('gated body', $body);
            $this->assertStringNotContainsString('QA gated tab', $body);
        } finally {
            \App\Admin\Support\PanelSlots::forget('account_settings.tab', 'qa-perm');
        }
    }

    public function test_a_tab_with_a_permission_is_shown_to_an_admin_who_holds_it_or_everything(): void
    {
        $this->withPermissionTab();
        try {
            $admin = $this->administrator();
            $page = $this->actingAs($admin, 'admin')->get('/admin/account-settings?tab=qa-perm')->assertOk()->getContent();
            $this->assertStringContainsString('gated body', $page);
            $this->assertStringContainsString('QA gated tab', $page);

            $holder = $this->employeeWithout();
            $this->grant($holder, 'qa.gated-tab');
            $mine = $this->actingAs(Admin::findOrFail($holder->id), 'admin')->get('/admin/account-settings?tab=qa-perm')->assertOk()->getContent();
            $this->assertStringContainsString('gated body', $mine);
        } finally {
            \App\Admin\Support\PanelSlots::forget('account_settings.tab', 'qa-perm');
        }
    }

    public function test_an_admin_who_is_not_an_administrator_but_holds_only_the_star_permission_sees_a_gated_tab(): void
    {
        $this->withPermissionTab();
        try {
            $star = $this->employeeWithout();
            $this->grant($star, '*');
            $body = $this->actingAs(Admin::findOrFail($star->id), 'admin')->get('/admin/account-settings?tab=qa-perm')->assertOk()->getContent();
            $this->assertStringContainsString('gated body', $body);
            $this->assertNotSame($this->adminRoleId('administrator'), (int) DB::table('admin_role_users')->where('user_id', $star->id)->value('role_id'));
        } finally {
            \App\Admin\Support\PanelSlots::forget('account_settings.tab', 'qa-perm');
        }
    }

    public function test_an_array_tab_parameter_opens_the_first_tab_instead_of_failing(): void
    {
        $page = $this->actingAs($this->administrator(), 'admin')->get('/admin/account-settings?tab[]=x')->assertOk()->getContent();
        $this->assertStringContainsString('account-settings/restore-period', $page);
    }

    public function test_a_period_that_is_not_a_whole_number_in_range_is_refused_and_nothing_changes(): void
    {
        $admin = $this->administrator();
        $this->actingAs($admin, 'admin')->post('/admin/account-settings/restore-period', ['days' => 45])->assertRedirect();
        try {
            foreach (['abc', '3.5', (string) (DeletedAccount::MAX_DAYS + 1), '-1', ''] as $bad) {
                $this->actingAs($admin, 'admin')->post('/admin/account-settings/restore-period', ['days' => $bad])->assertSessionHasErrors('days');
                $this->assertSame(45, DeletedAccount::days(), "'{$bad}' must not change the stored period");
            }
        } finally {
            (new SettingsService())->set(DeletedAccount::SETTING, '60');
        }
    }

    private function grant(Admin $admin, string $slug): void
    {
        DB::table('admin_permissions')->insertOrIgnore(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = (int) DB::table('admin_permissions')->where('slug', $slug)->value('id');
        $roleId = (int) DB::table('admin_role_users')->where('user_id', $admin->id)->value('role_id');
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
    }

    /** an employee who may open the page (browse-delete-account-details) and holds nothing else */
    private function employeeWithout(): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-emp-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA emp',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $role = (int) DB::table('admin_roles')->insertGetId(['name' => 'QA role ' . uniqid(), 'slug' => 'qa-role-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $role, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        $this->grant(Admin::findOrFail($id), 'browse-delete-account-details');

        return Admin::findOrFail($id);
    }

    public function test_the_old_reasons_tab_lands_on_the_new_page(): void
    {
        $this->actingAs($this->administrator(), 'admin')->get('/admin/delete-accounts')->assertRedirect(admin_url('account-settings'));
    }

    public function test_the_period_is_saved_from_the_new_page_and_checked(): void
    {
        $admin = $this->administrator();
        $this->actingAs($admin, 'admin')->post('/admin/account-settings/restore-period', ['days' => 30])->assertRedirect();
        $this->assertSame(30, DeletedAccount::days());

        $this->actingAs($admin, 'admin')->post('/admin/account-settings/restore-period', ['days' => 0])->assertSessionHasErrors('days');
        $this->assertSame(30, DeletedAccount::days());
        (new SettingsService())->set(DeletedAccount::SETTING, '60');
    }

    public function test_the_menu_and_its_permission_follow_the_move(): void
    {
        $settings = collect(AdminMenuRebuildSeeder::tree())->firstWhere('title', 'Settings');
        $users = collect(AdminMenuRebuildSeeder::tree())->firstWhere('title', 'Users');
        $this->assertSame('account-settings', $settings['children']['Account Settings']);
        $this->assertSame('trashed-users', $users['children']['Deleted Accounts']);
        $this->assertArrayNotHasKey('Account Deletion', $users['children']);

        $uris = (new \ReflectionClass(AdminMenuRebuildSeeder::class))->getReflectionConstant('URI_PERMISSION')->getValue();
        $this->assertSame('browse-delete-account-details', $uris['account-settings']);

        $this->assertStringContainsString('Account Settings', (string) file_get_contents(base_path('resources/admin/menu-order.manifest')));
    }
}
