<?php

namespace Tests\Feature\Security;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Encore\Admin\Grid\Model::setSort() built ORDER BY straight from the request:
 *   orderByRaw("CAST({$_sort[column]} AS {$_sort[cast]}) {$_sort[type]}")
 * with no allow-list, reachable on every laravel-admin grid (admin + every
 * portal). A low-permission account could smuggle arbitrary SQL through
 * `_sort[cast]` / `_sort[column]`.
 *
 * The permission row is asserted, never created.
 */
class GridSortInjectionTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    /** A grid with a real sortable column, reachable with browse-users. */
    private const SORTABLE_GRID = '/admin/auth/users';

    public function test_sort_cast_cannot_smuggle_raw_sql(): void
    {
        $admin = $this->accountsViewer();

        $sql = $this->capture(function () use ($admin) {
            $this->actingAs($admin, 'admin')
                ->get(self::SORTABLE_GRID . '?' . http_build_query([
                    '_sort' => [
                        'column' => 'id',
                        'type'   => 'asc',
                        'cast'   => 'SIGNED),(SELECT SLEEP(0.01)',
                    ],
                ]))
                ->assertOk();
        });

        $this->assertStringNotContainsString('SLEEP', strtoupper($sql), 'attacker cast reached raw SQL');
        $this->assertStringNotContainsString('SIGNED),(SELECT', strtoupper($sql), 'attacker cast reached raw SQL');
    }

    public function test_sort_column_cannot_smuggle_raw_sql(): void
    {
        $admin = $this->accountsViewer();

        $sql = $this->capture(function () use ($admin) {
            $this->actingAs($admin, 'admin')
                ->get(self::SORTABLE_GRID . '?' . http_build_query([
                    // Dotted, non-relation column -> setSort()'s JSON_EXTRACT
                    // branch wraps it in a raw Expression. JSON_EXTRACT(NULL, ...)
                    // is NULL, so unguarded this is VALID SQL that really runs.
                    '_sort' => [
                        'column' => "NULL.x'),(SELECT SLEEP(0)),JSON_EXTRACT(NULL,'$",
                        'type'   => 'asc',
                    ],
                ]))
                ->assertOk();
        });

        $this->assertStringNotContainsString('SLEEP', strtoupper($sql), 'attacker column reached raw SQL');
    }

    private function capture(callable $fn): string
    {
        $captured = [];
        DB::listen(function ($query) use (&$captured) {
            $captured[] = $query->sql;
        });
        $fn();
        DB::getEventDispatcher()->forget('Illuminate\Database\Events\QueryExecuted');

        return implode("\n", $captured);
    }

    private function accountsViewer(): Admin
    {
        $permissionId = DB::table('admin_permissions')->where('slug', 'browse-auth-users')->value('id');
        $this->assertNotNull($permissionId, 'browse-auth-users has no row');

        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'karim-150-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'karim',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('karim-150-' . uniqid());
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::find($adminId);
    }
}
