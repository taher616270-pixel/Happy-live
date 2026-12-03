<?php

namespace Modules\PaymentGateways\Tests\Feature\Admin;

use App\Admin\Support\UserRowActions;
use App\Models\Admin;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateways\Admin\Actions\UsersChargeAction;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * Owner 2026-11-16: the "Charge reports" link leaves the charge column of the users grid and is a line of the three-dots menu, shown by the
 * permission history-switch-charge-to-user (the page keeps its own guard).
 */
class ChargeReportsLinkIsInTheRowMenuTest extends RegressionTestCase
{
    private function actAs(string $roleSlug, array $permissions = []): void
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'rl_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'rl', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $role = $this->adminRoleId($roleSlug, ['name' => $roleSlug]);
        DB::table('admin_role_users')->insert(['role_id' => $role, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($permissions as $slug) {
            $permission = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['slug' => $slug, 'name' => $slug, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->updateOrInsert(['role_id' => $role, 'permission_id' => $permission], ['created_at' => now(), 'updated_at' => now()]);
        }
        Cache::increment('admin_perm_cache_version');
        $this->app['auth']->forgetGuards();
        $actor = Admin::findOrFail($id);
        $this->actingAs($actor, 'admin');
        $this->app['auth']->shouldUse('admin');
        \Encore\Admin\Facades\Admin::guard()->setUser($actor);
    }

    /** the labels of the buttons the menu collects for this admin on the users screen */
    private function menuUrls(object $admin): array
    {
        $row = new \App\Models\User();
        $row->id = 4242;
        $collected = new class
        {
            public array $buttons = [];

            public function add($button): void
            {
                $this->buttons[] = $button;
            }
        };
        UserRowActions::apply($collected, $row, 'users', $admin);

        return array_map(fn ($b) => method_exists($b, 'href') ? (string) $b->href() : '', $collected->buttons);
    }

    public function test_the_report_link_is_a_menu_entry_for_an_admin_with_the_history_permission(): void
    {
        $this->actAs('administrator');
        $this->assertSame('payment', UserRowActions::registered()['charge-reports'] ?? null);

        $urls = $this->menuUrls(\Encore\Admin\Facades\Admin::user());
        $this->assertContains(e(url('admin/user-charges-report/4242')), $urls);
    }

    public function test_an_admin_without_the_history_permission_has_no_such_entry(): void
    {
        $this->actAs('charge_only', ['add-switch-charge-to-user']);

        $urls = $this->menuUrls(\Encore\Admin\Facades\Admin::user());
        $this->assertNotContains(e(url('admin/user-charges-report/4242')), $urls);
    }

    public function test_the_charge_column_no_longer_draws_the_report_link(): void
    {
        $this->actAs('administrator');

        $html = (string) (new UsersChargeAction())->setUserId(4242)->html();

        $this->assertStringNotContainsString('user-charges-report', $html);
        $this->assertStringContainsString('charge_action', $html, 'the charge button stays');
    }
}
