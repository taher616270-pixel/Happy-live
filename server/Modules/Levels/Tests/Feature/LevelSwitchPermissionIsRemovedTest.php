<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/** `level-switch-users` guarded the direct level edit that is gone: the feature stops declaring it and a migration removes it, with its role links, saving them first. */
final class LevelSwitchPermissionIsRemovedTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const MIGRATION = 'Modules/Levels/Database/Migrations/2026_11_08_110000_remove_the_dead_level_switch_permission.php';

    private function backups(): array
    {
        return File::glob(storage_path('app/backups/levels-removed-permission-*.json'));
    }

    public function test_the_feature_no_longer_declares_it(): void
    {
        $declared = json_decode((string) file_get_contents(base_path('Modules/Levels/feature.json')), true)['slots']['panel_permissions'];

        $this->assertNotContains('level-switch-users', array_column($declared, 'key'));
        $this->assertContains('levels.add-exp', array_column($declared, 'key'), 'the grant permission stays');
    }

    public function test_the_migration_removes_the_row_and_its_role_links_and_down_brings_them_back(): void
    {
        $roleId = $this->adminRoleId('lv-switch-' . uniqid(), ['name' => 'lv-switch-' . uniqid()]);
        $pid = DB::table('admin_permissions')->where('slug', 'level-switch-users')->value('id')
            ?: DB::table('admin_permissions')->insertGetId(['name' => 'Level switch users', 'slug' => 'level-switch-users', 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $pid, 'created_at' => now(), 'updated_at' => now()]);
        $before = $this->backups();

        $migration = require base_path(self::MIGRATION);
        $migration->up();

        $this->assertFalse(DB::table('admin_permissions')->where('slug', 'level-switch-users')->exists());
        $this->assertFalse(DB::table('admin_role_permissions')->where('permission_id', $pid)->exists());
        $new = array_values(array_diff($this->backups(), $before));
        $this->assertCount(1, $new, 'the rows are saved before they go');
        $saved = json_decode(File::get($new[0]), true);
        $this->assertSame('level-switch-users', $saved['permission']['slug']);
        $this->assertContains($roleId, array_column($saved['roles'], 'role_id'));

        $migration->down();

        $this->assertTrue(DB::table('admin_permissions')->where('slug', 'level-switch-users')->exists());
        $this->assertTrue(DB::table('admin_role_permissions')->where('role_id', $roleId)->exists(), 'the role holds it again');

        File::delete($new[0]);
    }

    public function test_running_it_again_when_the_row_is_gone_changes_nothing(): void
    {
        DB::table('admin_permissions')->where('slug', 'level-switch-users')->delete();
        $before = $this->backups();

        (require base_path(self::MIGRATION))->up();

        $this->assertSame($before, $this->backups());
    }
}
