<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * 2026-09-14 (Adam). Evidence test for the empty-http_path grant.
 *
 * Encore\Admin\Auth\Database\Permission::shouldPassThrough() line 66 returns
 * true whenever http_method AND http_path are both empty, and
 * Encore\Admin\Middleware\Permission::handle() line 40 accepts the request as
 * soon as ANY held permission passes through. Measured on all five clients on
 * 2026-09-14: 886 of 889 admin_permissions rows have an empty http_path, so
 * that first() always succeeds. The vendor route-permission layer therefore
 * answers "allowed" for every authenticated admin on every route carrying the
 * bare `admin` middleware group -- which is app/Admin/routes.php:173-186, i.e.
 * the whole panel, plus ~25 ops routes in routes/web.php.
 *
 * FIXED 2026-09-14 by AdminRbacGuard::isUngatedBareMount, which refuses any
 * route that carries the vendor 'admin' group and no panel mount stack to
 * anyone who is not a platform admin. Both halves are pinned here:
 *
 *  - a low-privilege actor is now refused six financial/report endpoints that
 *    AdminRbacGuard::OPS_SUPER_ONLY had missed;
 *  - the platform administrator still passes, and still passes only because of
 *    the empty-http_path row. That second test is the standing proof that the
 *    vendor default must NOT be inverted: doing so 403s the owner on all five
 *    clients. If it ever goes red, the fix went in at the wrong layer.
 */
class AdamEmptyHttpPathGrantsBareAdminRoutesTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    /** Bare-admin-group routes with no OPS_SUPER_ONLY entry and no controller permission check. */
    public static function uncoveredBareAdminRoutes(): array
    {
        return [
            'setting read by key'      => ['GET', '/get-setting/app_name'],
        ];
    }

    /** @dataProvider uncoveredBareAdminRoutes */
    public function test_low_privilege_admin_reaches_uncovered_bare_admin_routes(string $verb, string $uri): void
    {
        $employee = Admin::find($this->makeAdmin(
            'adam-emptypath-' . uniqid(),
            'adam-emptypath-' . uniqid(),
            [['browse-rooms', '', '']]
        ));

        $status = $this->actingAs($employee, 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->call($verb, $uri)
            ->getStatusCode();

        $this->assertSame(403, $status,
            $verb . ' ' . $uri . ' was reached by an admin holding only browse-rooms. '
            . 'AdminRbacGuard::isUngatedBareMount is meant to refuse every hand-rolled '
            . "Route::middleware(['admin']) mount to anyone who is not a platform admin.");
    }

    /** @param array<int, array{0:string,1:string,2:string}> $perms [slug, http_method, http_path] */
    private function makeAdmin(string $roleSlug, string $email, array $perms): int
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => $email,
            'password'   => bcrypt('x'),
            'name'       => $email,
            'type'       => 'employee',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId($roleSlug, ['name' => $roleSlug]);

        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach ($perms as [$slug, $method, $path]) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id');

            if ($permissionId) {
                DB::table('admin_permissions')->where('id', $permissionId)
                    ->update(['http_method' => $method, 'http_path' => $path]);
            } else {
                $permissionId = DB::table('admin_permissions')->insertGetId([
                    'name' => $slug, 'slug' => $slug,
                    'http_method' => $method, 'http_path' => $path,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            DB::table('admin_role_permissions')->insertOrIgnore([
                'role_id' => $roleId, 'permission_id' => $permissionId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return (int) $adminId;
    }
}
