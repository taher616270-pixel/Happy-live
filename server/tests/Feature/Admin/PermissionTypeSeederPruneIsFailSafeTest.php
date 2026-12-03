<?php

namespace Tests\Feature\Admin;

use Database\Seeders\PermissionTypeSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 *
 * PermissionTypeSeeder runs on every deploy. Its prune used to delete every
 * admin_permissions row its tree did not declare, with every role's grant of
 * it, so a gate created by a migration and not mirrored in the tree was
 * stripped from all installed servers. The prune now deletes only slugs listed as
 * retired: a dead row lingering is acceptable, a live gate vanishing is not.
 *
 * The undeclared slug below is a stand-in for "a migration added a gate and
 * nobody touched the seeder" - it is the precondition, not the thing asserted.
 */
class PermissionTypeSeederPruneIsFailSafeTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;
    use \Tests\Concerns\LeavesTheDatabaseAsItFoundIt;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rememberTheDatabase();
    }

    public function test_a_retired_slug_is_still_removed_with_its_grants(): void
    {
        $slug = 'probe-retired-gate';
        \App\Support\FeatureRegistrations::retiredPermissions('probe', [$slug]);
        DB::table('admin_permissions')->where('slug', $slug)->delete();
        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('karim-prune-' . uniqid());
        DB::table('admin_role_permissions')->insert([
            'role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now(),
        ]);

        try {
            (new PermissionTypeSeeder())->run();
        } finally {
            \App\Support\FeatureRegistrations::retiredPermissions('probe', []);
        }

        $this->assertFalse(DB::table('admin_permissions')->where('slug', $slug)->exists());
        $this->assertFalse(DB::table('admin_role_permissions')->where('permission_id', $permissionId)->exists());
    }
}
