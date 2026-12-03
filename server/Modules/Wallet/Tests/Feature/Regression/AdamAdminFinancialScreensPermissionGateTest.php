<?php

namespace Modules\Wallet\Tests\Feature\Regression;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Modules\Wallet\Tests\Support\NeedsOtherFeatures;
use Tests\TestCase;

/**
 * 2026-09-06 (Adam). Admin screens that render other people's money and
 * never asked for a permission.
 *
 * Root cause, verified: EnforceResourcePermission only maps store/update/destroy
 * (ACTION_PERMISSIONS), and MainController only carries an inline
 * Permission::check inside index/create/show/edit. An action with a custom name,
 * or an index()/show() override that does not call parent::, is checked by
 * nothing at all. Measured across every route in the panel and its five sibling
 * portals: 2006 controller actions reachable behind admin auth, 490 of them
 * gated by neither mechanism nor by an inline check of their own.
 *
 * These were the financially loaded ones (the third, the reels gallery, is the reels feature's, not the wallet's):
 *
 *  - UserStatisticsController@index (admin/user-statistics) extends the plain
 *    framework Controller, not MainController, so neither mechanism applies.
 *    Renders balance, total charges, gift value sent/received and coin-game
 *    win/loss for any uid handed to it.
 *  - UserChargeHistoryController@indexCharge (admin/user-charge-history/{id})
 *    extends the bare vendor AdminController. Renders coins + USD of every
 *    charge for the id in the URL.
 *  - AdminReelController@index (admin/view/reels) overrides MainController's
 *    index() without calling parent::, so the browse-Real check never ran; its
 *    permission_name was only ever consumed by EnforceResourcePermission for
 *    update/destroy.
 */
class AdamAdminFinancialScreensPermissionGateTest extends TestCase
{
    use DatabaseTransactions;
    use NeedsOtherFeatures;
    use ProvisionsAdminRbac;

    public function test_user_statistics_refuses_an_admin_without_browse_users(): void
    {
        $employee = Admin::find($this->makeEmployee('adam-stats-low', ['browse-exchange']));

        $this->actingAs($employee, 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get('/admin/user-statistics')
            ->assertForbidden();
    }

    public function test_user_statistics_still_opens_for_a_browse_users_holder(): void
    {
        $employee = Admin::find($this->makeEmployee('adam-stats-ok', ['browse-users']));

        $this->actingAs($employee, 'admin')
            ->get('/admin/user-statistics')
            ->assertOk();
    }

    public function test_user_charge_history_refuses_an_unrelated_permission_holder(): void
    {
        $this->needs([], ['admin/user-charge-history']);
        $employee = Admin::find($this->makeEmployee('adam-charge-low', ['browse-exchange']));

        $this->actingAs($employee, 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get('/admin/user-charge-history/1?scope=charge-to')
            ->assertForbidden();
    }

    /**
     * The screen has two legitimate entry points gated by different slugs; the
     * Reset-balance grid links here and its operator holds browse-reset-user-earnings.
     * Requiring only the charge-to-user slug would have locked that operator out,
     * so both are accepted - and this half proves the gate did not do that.
     */
    public function test_user_charge_history_still_opens_for_the_reset_balance_operator(): void
    {
        $employee = Admin::find($this->makeEmployee('adam-charge-ok', ['browse-reset-user-earnings']));

        $response = $this->actingAs($employee, 'admin')
            ->get('/admin/user-charge-history/1?scope=charge-to');

        $this->assertNotSame(403, $response->getStatusCode(),
            'A browse-reset-user-earnings holder was refused the charge-history screen its own grid links to.');
    }

    /**
     * The inventory this session started from claimed SettingController::index
     * overrides index() WITHOUT calling parent::index(), leaving the Settings
     * page (payment gateway keys rendered into the HTML) ungated. It does call
     * parent::index() - SettingController.php:49 - so the browse-settings check
     * does run. Pinned here so the claim is settled by a test rather than
     * re-litigated, and so a future refactor that drops the parent:: call fails
     * loudly instead of silently reopening it.
     */
    public function test_settings_page_is_gated_and_was_never_the_hole_it_was_reported_to_be(): void
    {
        $employee = Admin::find($this->makeEmployee('adam-settings-low', ['browse-exchange']));

        $this->actingAs($employee, 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get('/admin/settings')
            ->assertForbidden();
    }

    private function makeEmployee(string $tag, array $permissionSlugs): int
    {
        $suffix = uniqid();

        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => $tag . '-' . $suffix,
            'password'   => bcrypt('x'),
            'name'       => 'Adam-' . $tag,
            'type'       => 'employee',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId($tag . '-' . $suffix, ['name' => 'Adam ' . $tag]);

        DB::table('admin_role_users')->insert([
            'role_id'    => $roleId,
            'user_id'    => $adminId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($permissionSlugs as $slug) {
            DB::table('admin_role_permissions')->insert([
                'role_id'       => $roleId,
                'permission_id' => $this->reusePermissionId($slug),
                'created_at'    => now(),
                'updated_at'    => now(),
            ]);
        }

        return (int) $adminId;
    }

    private function reusePermissionId(string $slug): int
    {
        $existing = DB::table('admin_permissions')->where('slug', $slug)->value('id');

        if ($existing) {
            return (int) $existing;
        }

        return (int) DB::table('admin_permissions')->insertGetId([
            'name'        => $slug,
            'slug'        => $slug,
            'http_method' => '',
            'http_path'   => '',
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);
    }
}
