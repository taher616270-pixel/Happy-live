<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\FeatureInstaller;
use App\Features\FeatureRemover;
use App\Features\PanelMenuGate;
use App\Features\PanelSlotsApplier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Nothing of an uninstalled feature appears in the panel: feature:remove also deletes the permission rows the feature planted (with the role
 * grants, the types and the role-form tab that held only them), unless another installed feature declares the same permission. Reinstalling
 * plants them again.
 */
final class FeatureRemoveDropsItsPermissionsTest extends TestCase
{
    use DatabaseTransactions;

    private string $root;

    private array $manifest;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        PanelMenuGate::useDefault(null);
        $this->root = sys_get_temp_dir() . '/feature-remove-perm-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/Modules/RmPerm', 0777, true);
        $this->manifest = [
            'contract' => '2.1', 'slug' => 'rmperm', 'kind' => 'feature', 'version' => '1.0.0',
            'name' => ['key' => 'rmperm::feature.name'], 'description' => ['key' => 'rmperm::feature.description'],
            'slots' => ['panel_permissions' => [
                ['key' => 'rmperm.view', 'category' => 'RM Perm Tab'],
                ['key' => 'rmperm.edit', 'category' => 'RM Perm Tab'],
            ]],
        ];
        file_put_contents($this->root . '/Modules/RmPerm/feature.json', json_encode($this->manifest));
        \Tests\Support\FeatureFixture::complete($this->root . '/Modules/RmPerm');
        file_put_contents($this->root . '/modules_statuses.json', '{}');
    }

    protected function tearDown(): void
    {
        foreach (['/Modules/RmPerm/feature.json', '/modules_statuses.json', '/modules_statuses.json.lock'] as $f) {
            @unlink($this->root . $f);
        }
        @rmdir($this->root . '/Modules/RmPerm');
        @rmdir($this->root . '/Modules');
        @rmdir($this->root);
        parent::tearDown();
    }

    private function install(): void
    {
        $installer = new FeatureInstaller($this->root . '/Modules', $this->root . '/modules_statuses.json');
        $plan = $installer->plan('rmperm');
        $this->assertSame([], $plan['errors']);
        $installer->apply($plan);
    }

    private function remove(): void
    {
        (new FeatureRemover($this->root . '/Modules', $this->root . '/modules_statuses.json', $this->root . '/features.php'))->apply('rmperm', false);
    }

    private function id(string $slug): ?int
    {
        $id = DB::table('admin_permissions')->where('slug', $slug)->value('id');

        return $id === null ? null : (int) $id;
    }

    public function test_remove_deletes_its_permissions_their_grants_types_and_tab_and_reinstall_plants_them_again(): void
    {
        $this->install();
        $viewId = $this->id('rmperm.view');
        $this->assertNotNull($viewId);
        $roleId = (int) DB::table('admin_roles')->insertGetId(['name' => 'rm perm role', 'slug' => 'rm-perm-role-' . bin2hex(random_bytes(3)), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $viewId, 'created_at' => now(), 'updated_at' => now()]);
        $stranger = (int) DB::table('admin_permissions')->insertGetId(['name' => 'Not ours', 'slug' => 'rmperm-stranger', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertTrue(DB::table('role_categories')->where('slug', 'RM Perm Tab')->exists());

        $this->remove();

        $this->assertNull($this->id('rmperm.view'));
        $this->assertNull($this->id('rmperm.edit'));
        $this->assertSame(0, DB::table('admin_role_permissions')->where('permission_id', $viewId)->count(), 'the grants of the deleted permission go with it');
        $this->assertSame(0, DB::table('permission_types')->where('permission_id', $viewId)->count());
        $this->assertFalse(DB::table('role_categories')->where('slug', 'RM Perm Tab')->exists(), 'the tab that held only its permissions goes');
        $this->assertSame($stranger, $this->id('rmperm-stranger'), 'a permission the feature never declared stays');
        $this->assertSame(0, DB::table('feature_panel_rows')->where(['feature_slug' => 'rmperm', 'kind' => 'permission'])->count(), 'its records go, or a reinstall would think they were deleted on purpose');

        $this->install();
        $this->assertNotNull($this->id('rmperm.view'), 'reinstalling plants them again');
        $this->assertNotNull($this->id('rmperm.edit'));
    }

    public function test_a_permission_another_installed_feature_declares_stays(): void
    {
        $this->install();
        $other = ['slug' => 'rmother', 'slots' => ['panel_permissions' => [['key' => 'rmperm.view']]]];

        (new PanelSlotsApplier())->remove($this->manifest, 'rmperm', [$other]);

        $this->assertNotNull($this->id('rmperm.view'), 'still declared by an installed feature');
        $this->assertNull($this->id('rmperm.edit'));
    }
}
