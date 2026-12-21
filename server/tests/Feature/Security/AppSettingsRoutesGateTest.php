<?php

namespace Tests\Feature\Security;

use App\Models\Admin;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\IsolatesAppSettingsFile;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * MEASURES who can write the forced-update flags through the five
 * AppSettingsController routes (routes/web.php:240-245).
 *
 * The containing group carries no permission middleware, and
 * AppSettingsController extends App\Http\Controllers\Controller - NOT
 * MainController - so EnforceResourcePermission (hung off
 * MainController::getMiddleware()) never runs for it. The only gate is the
 * inline Permission::check('edit-updates') at the top of each action, which a
 * grep of routes/web.php cannot see.
 *
 * Permission::error() ends in Pjax::respond() -> send() -> exit
 * (vendor/encore/laravel-admin/src/Middleware/Pjax.php:56), which would kill
 * the PHPUnit process. Every deny request below therefore sends
 * X-Requested-With: XMLHttpRequest so Permission::error() takes the
 * abort(403) branch instead.
 */
class AppSettingsRoutesGateTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;
    use IsolatesAppSettingsFile;

    /** All four routes registered on AppSettingsController. */
    private const ROUTES = [
        'admin/android-setting',
        'admin/ios-setting',
        'admin/huawi-setting',
        'admin/postAddSitin',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->backupAppSettingsFiles(json_encode([
            'android_min_version'  => 100,
            'android_version_names' => json_encode(['999' => '9.9.9']),
        ]));
    }

    protected function tearDown(): void
    {
        $this->restoreAppSettingsFiles();
        parent::tearDown();
    }

    private function makeEmployee(): int
    {
        return (int) DB::table('admin_users')->insertGetId([
            'email'   => 'probe-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'probe',
            'type'       => 'employee',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Seeded slugs only. This used to insert the slug when missing, which meant
     * a test granting a permission also created the very row it then asserted
     * on - it stayed green on a database with no such permission at all.
     */
    private function permissionId(string $slug): int
    {
        $id = DB::table('admin_permissions')->where('slug', $slug)->value('id');

        $this->assertNotNull($id, "fixture missing: admin_permissions has no seeded '{$slug}' row");

        return (int) $id;
    }

    private function grantPermission(int $adminId, string $slug): void
    {
        DB::table('admin_user_permissions')->insert([
            'user_id'       => $adminId,
            'permission_id' => $this->permissionId($slug),
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);
    }

    /** Grant through an ad-hoc ROLE carrying the permission. */
    private function grantViaRole(int $adminId, string $permissionSlug): void
    {
        $roleId = $this->adminRoleId('probe-role-' . substr(md5($permissionSlug . $adminId), 0, 8));

        DB::table('admin_role_permissions')->insert([
            'role_id'       => $roleId,
            'permission_id' => $this->permissionId($permissionSlug),
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);
        DB::table('admin_role_users')->insert([
            'user_id'    => $adminId,
            'role_id'    => $roleId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function login(int $adminId): void
    {
        Auth::shouldUse('admin');
        AdminFacade::guard()->login(Admin::find($adminId));
    }

    private function postAjax(string $uri, array $payload = [])
    {
        return $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post($uri, $payload);
    }

    /** An authenticated employee holding ONE unrelated permission. */
    public function test_employee_with_unrelated_permission_is_denied_on_all_five_routes(): void
    {
        $id = $this->makeEmployee();
        $this->grantViaRole($id, 'browse-users');
        $this->login($id);

        foreach (self::ROUTES as $uri) {
            $res = $this->postAjax($uri, [
                'android_min_version'     => '9.9.9',
                'android_update_required' => 1,
                'unknown_field'             => 'on',
            ]);

            $this->assertSame(
                403,
                $res->getStatusCode(),
                "UNGATED WRITE: {$uri} accepted a POST from an employee holding only browse-users"
            );
        }

        $this->assertSame(
            100,
            (int) settings()->get('android_min_version'),
            'android_min_version was mutated by an unauthorised employee'
        );
    }

    /**
     * Prod-shaped state: a prod-shaped DB has 262 admin_permissions rows and NONE
     * of them is edit-updates. This pins what that means - the gate fails
     * CLOSED, it does not fall open.
     */
    public function test_gate_fails_closed_when_edit_updates_slug_is_absent(): void
    {
        $id = $this->makeEmployee();
        $this->grantPermission($id, 'browse-users');
        $this->login($id);

        DB::table('admin_permissions')->where('slug', 'edit-updates')->delete();

        $res = $this->postAjax('admin/postAddSitin', ['unknown_field' => 'on']);
        $this->assertSame(403, $res->getStatusCode());
    }
}
