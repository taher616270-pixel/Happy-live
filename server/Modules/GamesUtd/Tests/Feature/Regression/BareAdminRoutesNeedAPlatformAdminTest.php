<?php

namespace Modules\GamesUtd\Tests\Feature\Regression;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * A route that carries the vendor 'admin' middleware group without the panel's own stack is refused to anyone who is
 * not a platform admin (AdminRbacGuard::isUngatedBareMount).
 *
 *  - a low-privilege account is refused the report endpoints;
 *  - the platform admin still passes through his permission row with an empty http_path, so that vendor default must
 * not be inverted.
 */
class BareAdminRoutesNeedAPlatformAdminTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    /** Routes of the bare admin group with no permission check of their own. */
    public static function uncoveredBareAdminRoutes(): array
    {
        return [
            'coin game archive report' => ['GET', '/coin-game-archive-report'],
        ];
    }

    /** @dataProvider uncoveredBareAdminRoutes */
    public function test_a_low_privilege_admin_is_refused_the_bare_admin_routes(string $verb, string $uri): void
    {
        $employee = Admin::find($this->makeAdmin(
            'qa-emptypath-' . uniqid(),
            'qa-emptypath-' . uniqid(),
            [['browse-qa-empty-path', '', '']]
        ));

        $status = $this->actingAs($employee, 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->call($verb, $uri)
            ->getStatusCode();

        $this->assertSame(403, $status,
            $verb . ' ' . $uri . ' was reached by an admin holding only browse-qa-empty-path. '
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
