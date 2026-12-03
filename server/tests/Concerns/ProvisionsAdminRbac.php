<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\DB;

/**
 * Get-or-create fixtures for the encore admin RBAC tables.
 *
 * `admin_roles.slug` carries a UNIQUE index, and the super roles
 * ('administrator', 'admin', 'developer') ship via migrations. A raw insertGetId() of one of those rows
 * therefore dies with SQLSTATE 1062 on every database that already has it,
 * which is any database that has been migrated.
 *
 * The dedicated `appgo_qa_test` schema hides the bug: it drifted to zero rows in
 * `admin_roles`, so the raw insert always succeeds there and the suite looks
 * green while being unrunnable anywhere else.
 *
 * Reuse the seeded row when it exists, insert only when it does not. Both
 * branches hand the caller the same thing - the id of a role with that slug -
 * so no assertion changes meaning.
 *
 * Lives in one place on purpose: this guard used to be re-derived by hand, file
 * by file, and the files that never got the treatment are exactly the ones that
 * broke.
 */
trait ProvisionsAdminRbac
{
    /**
     * Id of the `admin_roles` row with this slug, inserting it only if absent.
     *
     * $overrides fills the non-unique columns (name, type, ...) on the insert
     * branch; the slug is always the one that was asked for.
     */
    protected function adminRoleId(string $slug, array $overrides = []): int
    {
        $existing = DB::table('admin_roles')->where('slug', $slug)->value('id');

        if (! $existing) {
            $existing = (int) DB::table('admin_roles')->insertGetId(array_merge(
                [
                    'name'       => ucfirst($slug),
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                $overrides,
                ['slug' => $slug]
            ));
        }

        if ($slug === 'administrator') {
            $this->ensureWildcardPermission((int) $existing);
        }

        return (int) $existing;
    }

    /**
     * The administrator role holds the '*' permission on every real database (a rebuilt test database has the role from the
     * seeder-less migrations but not that grant, and every admin page then answers "Permission denied" and exits). Get-or-create,
     * so a database that already has it is untouched.
     */
    private function ensureWildcardPermission(int $roleId): void
    {
        $permissionId = DB::table('admin_permissions')->where('slug', '*')->value('id')
            ?? DB::table('admin_permissions')->insertGetId([
                'name' => 'All permission', 'slug' => '*', 'http_method' => '', 'http_path' => '*',
                'created_at' => now(), 'updated_at' => now(),
            ]);

        // the pivot has no unique key: look before inserting, or every call adds a row
        if (! DB::table('admin_role_permissions')->where('role_id', $roleId)->where('permission_id', $permissionId)->exists()) {
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        }
    }
}
