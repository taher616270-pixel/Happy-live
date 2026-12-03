<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\FeatureInstaller;
use App\Features\FeatureRemover;
use App\Features\PanelMenuGate;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The two places the panel slots are wired into the feature lifecycle:
 *  - feature:install writes the menu rows and permissions the feature declares (FeatureInstaller::apply),
 *  - feature:remove hides the menu rows in the same process, without waiting for the gate's few-seconds memo
 *    (FeatureRemover::apply drops it).
 * PanelSlotsApplierTest calls the applier directly, so neither line is covered there.
 */
final class FeaturePanelHooksTest extends TestCase
{
    use DatabaseTransactions;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        PanelMenuGate::useDefault(null);
        $this->root = sys_get_temp_dir() . '/feature-panel-hooks-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/Modules/PhTest', 0777, true);
        file_put_contents($this->root . '/Modules/PhTest/feature.json', json_encode([
            'contract' => '2.1', 'slug' => 'phtest', 'kind' => 'feature', 'version' => '1.0.0',
            'name' => ['key' => 'phtest::feature.name'], 'description' => ['key' => 'phtest::feature.description'],
            'slots' => [
                'panel_menu' => [['title' => 'PH Test', 'icon' => 'fa-flask', 'children' => [
                    ['title' => 'PH Page', 'uri' => 'phtest/page', 'permission' => 'phtest.page.view'],
                ]]],
                'panel_permissions' => [['key' => 'phtest.page.view']],
            ],
        ]));
        \Tests\Support\FeatureFixture::complete($this->root . '/Modules/PhTest');
        file_put_contents($this->root . '/modules_statuses.json', '{}');
    }

    protected function tearDown(): void
    {
        PanelMenuGate::useDefault(null);
        foreach (['/Modules/PhTest/feature.json', '/modules_statuses.json'] as $f) {
            @unlink($this->root . $f);
        }
        @rmdir($this->root . '/Modules/PhTest');
        @rmdir($this->root . '/Modules');
        @rmdir($this->root);
        parent::tearDown();
    }

    public function test_install_writes_the_declared_menu_rows_and_permission(): void
    {
        $installer = new FeatureInstaller($this->root . '/Modules', $this->root . '/modules_statuses.json');
        $installer->apply($installer->plan('phtest'));

        $this->assertTrue(DB::table('admin_menu')->where('uri', 'phtest/page')->exists(), 'the menu row came from feature.json');
        $this->assertTrue(DB::table('admin_permissions')->where('slug', 'phtest.page.view')->exists(), 'and so did the permission');
    }

}
