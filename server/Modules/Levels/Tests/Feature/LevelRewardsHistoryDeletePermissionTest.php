<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature;

use App\Admin\Support\HandleActionPolicy;
use App\Admin\Support\HandleActionRegistry;
use App\Models\Admin;
use Encore\Admin\Grid\Actions\Delete;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Levels\Entities\WinnerLevelInterval;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Deleting a row of the level rewards history (the winners of every level reward) is gated by the `level-rewards-history` delete
 * permission, listed by the levels (the table is the levels').
 */
final class LevelRewardsHistoryDeletePermissionTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions;

    private function employeeWith(array $slugs): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-rlh-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA rlh',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleSlug = 'qa-rlh-' . uniqid();
        $roleId = $this->adminRoleId($roleSlug, ['name' => $roleSlug]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($slugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->updateOrInsert(['role_id' => $roleId, 'permission_id' => $permissionId], ['created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    public function test_the_entry_is_listed_by_the_levels_under_the_rewards_history_permission(): void
    {
        $this->assertSame('level-rewards-history', HandleActionPolicy::deletePermissions()[WinnerLevelInterval::class] ?? null);
        $this->assertSame('levels', HandleActionRegistry::listedBy('deletePermissions', WinnerLevelInterval::class));
    }

    public function test_a_generic_delete_of_a_history_row_needs_the_level_rewards_history_permission(): void
    {
        $row = fn () => WinnerLevelInterval::query()->make();

        $allowed = $this->employeeWith(['delete-level-rewards-history']);
        $this->assertNull(HandleActionPolicy::refusal($allowed, Delete::class, WinnerLevelInterval::class, $row));

        $denied = $this->employeeWith(['delete-level-interval']);
        $this->assertNotNull(HandleActionPolicy::refusal($denied, Delete::class, WinnerLevelInterval::class, $row));
    }

    public function test_without_the_levels_the_model_is_not_in_the_assembled_list(): void
    {
        HandleActionRegistry::flush();

        $this->assertArrayNotHasKey(WinnerLevelInterval::class, HandleActionPolicy::deletePermissions());
    }
}
