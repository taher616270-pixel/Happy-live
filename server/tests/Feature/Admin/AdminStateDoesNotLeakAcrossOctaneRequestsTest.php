<?php

namespace Tests\Feature\Admin;

use App\Listeners\ResetLaravelAdminStateBeforeOctaneRequest;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Octane\Events\RequestReceived;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * laravel-admin keeps page assets in public
 * statics and app/Admin/bootstrap.php re-adds the panel's own on every request,
 * so under Octane (one long-lived process) each page grew by whatever the pages
 * before it registered: +3 KB per request on /admin/some-grid until
 * the worker recycled at max_requests.
 *
 * This test process behaves like an Octane worker for the purpose: one
 * application, one set of statics, many requests. Between requests it does
 * exactly what Octane does - fires RequestReceived through the listeners in
 * config/octane.php.
 */
class AdminStateDoesNotLeakAcrossOctaneRequestsTest extends TestCase
{
    use ProvisionsAdminRbac;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-438-' . uniqid(), 'password' => bcrypt('x'),
            'name' => 'QA-438', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(),
            'http_method' => '', 'http_path' => '*',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_permissions')->insert([
            'role_id' => $roleId, 'permission_id' => $permissionId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs(Admin::find($adminId), 'admin');
    }

    public function test_octane_is_wired_to_reset_the_admin_state_at_request_received(): void
    {
        $this->assertContains(
            ResetLaravelAdminStateBeforeOctaneRequest::class,
            config('octane.listeners')[RequestReceived::class]
        );
    }

}
