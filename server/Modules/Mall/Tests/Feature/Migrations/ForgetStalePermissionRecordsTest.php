<?php

namespace Modules\Mall\Tests\Feature\Migrations;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 2026_11_06_100000: the two permission records the store kept after its manifest stopped declaring them are forgotten; the permissions,
 * the records of the features that declare them and the store's other records stay.
 */
class ForgetStalePermissionRecordsTest extends TestCase
{
    use DatabaseTransactions;

    private function migration(): object
    {
        return require base_path('Modules/Mall/Database/Migrations/2026_11_06_100000_forget_the_permission_records_the_store_no_longer_declares.php');
    }

    private function record(string $slug, string $key, string $kind = 'permission'): void
    {
        DB::table('feature_panel_rows')->updateOrInsert(['feature_slug' => $slug, 'kind' => $kind, 'ref_key' => $key], ['ref_id' => 1, 'created_at' => now()]);
    }

    private function has(string $slug, string $key): bool
    {
        return DB::table('feature_panel_rows')->where(['feature_slug' => $slug, 'kind' => 'permission', 'ref_key' => $key])->exists();
    }

    public function test_only_the_stores_two_stale_permission_records_go(): void
    {
        foreach (['edit-free-users', 'edit-users-family', 'browse-wares'] as $key) {
            $this->record('mall', $key);
        }
        $this->record('family', 'edit-users-family');
        $this->record('agencies', 'edit-free-users');
        $this->record('mall', 'edit-free-users', 'menu');
        $permissions = DB::table('admin_permissions')->count();

        $this->migration()->up();
        $this->migration()->up();

        $this->assertFalse($this->has('mall', 'edit-free-users'));
        $this->assertFalse($this->has('mall', 'edit-users-family'));
        $this->assertTrue($this->has('mall', 'browse-wares'), 'the store keeps the records it declares');
        $this->assertTrue($this->has('family', 'edit-users-family'), 'the feature that declares it keeps its record');
        $this->assertTrue($this->has('agencies', 'edit-free-users'));
        $this->assertTrue(DB::table('feature_panel_rows')->where(['feature_slug' => 'mall', 'kind' => 'menu', 'ref_key' => 'edit-free-users'])->exists());
        $this->assertSame($permissions, DB::table('admin_permissions')->count(), 'no permission is deleted');
    }
}
