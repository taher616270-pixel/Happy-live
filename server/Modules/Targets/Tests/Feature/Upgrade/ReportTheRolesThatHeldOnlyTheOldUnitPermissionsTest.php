<?php

namespace Modules\Targets\Tests\Feature\Upgrade;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Targets\Database\UpgradeTasks\ReportTheRolesThatHeldOnlyTheOldUnitPermissions;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The roles that held the retired unit-target permissions without the target settings ones are written to the log,
 * with what they held and what they lack, and nothing is granted or removed; a role holding '*' is not listed. The manifest runs the task.
 */
final class ReportTheRolesThatHeldOnlyTheOldUnitPermissionsTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function role(string $slug, array $permissions): void
    {
        $roleId = $this->adminRoleId($slug);
        foreach ($permissions as $permission) {
            $pid = (int) (DB::table('admin_permissions')->where('slug', $permission)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['name' => $permission . '-' . uniqid(), 'slug' => $permission, 'created_at' => now(), 'updated_at' => now()]));
            DB::table('admin_role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $pid]);
        }
    }

    public function test_the_roles_that_lost_the_unit_price_are_written_to_the_log_and_nothing_is_changed(): void
    {
        $tag = 'qa-unitroles-' . uniqid();
        $this->role("{$tag}-a-browse-only", ['browse-unit-target']);
        $this->role("{$tag}-b-edit-with-browse", ['edit-unit-target', 'agencies.browse-target-settings']);
        $this->role("{$tag}-c-has-both", ['create-unit-target', 'agencies.browse-target-settings', 'agencies.edit-target-settings']);
        $this->role("{$tag}-d-everything", ['browse-unit-target', '*']);
        $this->role("{$tag}-e-new-only", ['agencies.browse-target-settings']);

        $task = new ReportTheRolesThatHeldOnlyTheOldUnitPermissions();
        $ours = array_values(array_filter($task->roles(), fn (array $r) => str_starts_with($r['role'], $tag)));

        $this->assertSame([
            ['role' => "{$tag}-a-browse-only", 'held' => ['browse-unit-target'], 'lacks' => ['agencies.browse-target-settings']],
            ['role' => "{$tag}-b-edit-with-browse", 'held' => ['edit-unit-target'], 'lacks' => ['agencies.edit-target-settings']],
        ], array_map(fn (array $r) => ['role' => $r['role'], 'held' => $r['held'], 'lacks' => $r['lacks']], $ours));

        $grants = DB::table('admin_role_permissions')->count();
        $logged = [];
        Log::shouldReceive('error')->andReturnUsing(function (string $message) use (&$logged) {
            $logged[] = $message;
        });

        $count = $task->run();

        $this->assertSame(count($task->roles()), $count, 'it reports how many roles it listed');
        $this->assertCount(1, $logged, 'one line in the log');
        $this->assertStringContainsString("{$tag}-a-browse-only", $logged[0]);
        $this->assertStringContainsString("{$tag}-b-edit-with-browse", $logged[0]);
        $this->assertStringNotContainsString("{$tag}-c-has-both", $logged[0]);
        $this->assertStringNotContainsString("{$tag}-d-everything", $logged[0], "a role holding '*' is not listed");
        $this->assertStringNotContainsString("{$tag}-e-new-only", $logged[0]);
        $this->assertSame($grants, DB::table('admin_role_permissions')->count(), 'nothing was granted or removed');
    }

    public function test_the_manifest_runs_the_task(): void
    {
        $manifest = json_decode((string) file_get_contents(base_path('Modules/Targets/feature.json')), true);

        $this->assertContains(ReportTheRolesThatHeldOnlyTheOldUnitPermissions::class, $manifest['slots']['data']['upgrade_tasks'] ?? []);
    }
}
