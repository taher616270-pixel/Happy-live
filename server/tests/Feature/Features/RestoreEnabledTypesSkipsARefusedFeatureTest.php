<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\PanelSlotsApplier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * PermissionTypeSeeder ends by giving back the types of the permissions the enabled features planted (restoreEnabledTypes). An enabled module the applier refuses
 * (it declares a legacy slug and is not a signed first-party module: the catalogue is the review) threw out of that call, and with it went the seeding of the whole
 * deploy surface of the database: no feature permission was planted, and every test that needs one failed. A refused feature now gives back nothing and the
 * others are restored.
 */
final class RestoreEnabledTypesSkipsARefusedFeatureTest extends TestCase
{
    use DatabaseTransactions;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/restore-types-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/Modules', 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->root . '/Modules/*/*') ?: [] as $f) {
            @unlink($f);
        }
        foreach (glob($this->root . '/Modules/*', GLOB_ONLYDIR) ?: [] as $d) {
            @rmdir($d);
        }
        @unlink($this->root . '/statuses.json');
        @rmdir($this->root . '/Modules');
        @rmdir($this->root);
        parent::tearDown();
    }

    private function module(string $dir, string $slug, string $key, bool $legacy): void
    {
        mkdir($this->root . "/Modules/{$dir}", 0777, true);
        file_put_contents($this->root . "/Modules/{$dir}/feature.json", json_encode([
            'contract' => '2.1', 'slug' => $slug, 'kind' => 'feature', 'version' => '1.0.0', 'module' => $dir,
            'slots' => ['panel_permissions' => [['key' => $key, 'legacy' => $legacy, 'category' => 'general', 'default_positions' => ['admin']]]],
        ]));
    }

    public function test_a_refused_feature_is_skipped_and_the_others_get_their_types_back(): void
    {
        // a module nobody signed that keeps a legacy slug: refused; and an ordinary one whose permission is planted and recorded
        $this->module('ZzUnsigned', 'zz_unsigned', 'browse-zz-unsigned', true);
        $this->module('ZzGood', 'zz_good', 'zz_good.browse', false);
        file_put_contents($this->root . '/statuses.json', json_encode(['ZzUnsigned' => true, 'ZzGood' => true]));
        $id = (int) DB::table('admin_permissions')->insertGetId(['slug' => 'zz_good.browse', 'name' => 'zz good', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('feature_panel_rows')->insert(['feature_slug' => 'zz_good', 'kind' => 'permission', 'ref_key' => 'zz_good.browse', 'ref_id' => $id, 'created_at' => now()]);

        $out = (new PanelSlotsApplier())->restoreEnabledTypes($this->root . '/Modules', $this->root . '/statuses.json');

        $this->assertSame(0, $out['zz_unsigned'], 'the refused feature gave back nothing');
        $this->assertSame(1, $out['zz_good'], 'the next feature was restored after it');
        $this->assertTrue(DB::table('permission_types')->where('permission_id', $id)->where('type', 'admin')->exists());
    }
}
