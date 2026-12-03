<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Refunds;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Youssef 2026-11-21 (moved into the module by fady): the refunds page for a staffer who holds ANOTHER permission (edit-settings), not none at all, is
 * refused. The page's own Permission::check is what stops him (a staffer with no permission at all is stopped earlier, so that test proved nothing).
 */
final class PaymentRefundsPagePermissionTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    public function test_a_staffer_with_another_permission_cannot_open_the_refunds_page(): void
    {
        $roleId = $this->adminRoleId('qa-ysf-settings-only', ['name' => 'QA settings only']);
        DB::table('admin_permissions')->updateOrInsert(['slug' => 'edit-settings'], ['name' => 'edit settings', 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->updateOrInsert(['role_id' => $roleId, 'permission_id' => DB::table('admin_permissions')->where('slug', 'edit-settings')->value('id')], ['created_at' => now(), 'updated_at' => now()]);
        $id = DB::table('admin_users')->insertGetId(['email' => 'qa-ysf-gpr-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA YSF', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $staff = Admin::find($id);
        $this->assertTrue($staff->can('edit-settings'));
        $this->assertFalse($staff->can('payment_gateways.browse-refunds'));

        $response = $this->actingAs($staff, 'admin')->get('/admin/payment-refunds', ['X-Requested-With' => 'XMLHttpRequest']);

        $this->assertContains($response->getStatusCode(), [302, 401, 403], 'a staffer without the refunds permission opened the page: ' . $response->getStatusCode());
    }
}
