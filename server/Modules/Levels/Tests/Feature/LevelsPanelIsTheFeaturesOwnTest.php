<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature;

use App\Features\FeatureRegistry;
use App\Features\FeatureScreens;
use App\Features\PanelSlotsApplier;
use App\Models\Admin;
use Modules\Levels\Contracts\UserLevelReader;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Modules\Levels\Admin\Controllers\ChangeLevelHistoryController;
use Modules\Levels\Admin\Controllers\VipController;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The levels panel (screens, menu, permissions) is declared by Modules/Levels/feature.json and nothing in the base names it, and the
 * level reader reads the gift totals through the ledger port: with the gifts feature absent it answers 0 and nothing falls over.
 */
final class LevelsPanelIsTheFeaturesOwnTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const PAGES = ['admin/vips', 'admin/change-level-histories', 'admin/level-intervals', 'admin/winner-level-intervals', 'admin/reward_level_interval/1'];

    private function switch(int $status): void
    {
        DB::table('app_features')->updateOrInsert(['slug' => 'levels'], ['name' => 'levels', 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
        Cache::forget('app_feature_status_levels');
    }

    protected function tearDown(): void
    {
        Cache::forget('app_feature_status_levels');
        parent::tearDown();
    }

    private function superAdmin(): Admin
    {
        $adminId = DB::table('admin_users')->insertGetId(['email' => 'lv-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'lv', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $roleId = $this->adminRoleId('lv-role-' . uniqid());
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->where('slug', '*')->value('id');
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::find($adminId);
    }

    public function test_the_screens_are_registered_by_the_feature_and_close_with_its_switch(): void
    {
        $screens = app(FeatureScreens::class);

        $this->switch(0);
        foreach (self::PAGES as $path) {
            $this->assertNotNull($screens->closedFeatureForPath($path), "{$path} stays open with the levels switch closed");
        }

        $this->switch(1);
        foreach (self::PAGES as $path) {
            $this->assertNull($screens->closedFeatureForPath($path), "{$path} is closed with the levels switch open");
        }
    }

    public function test_the_controllers_live_in_the_module_and_the_routes_point_at_them(): void
    {
        $this->assertFileDoesNotExist(base_path('app/Admin/Controllers/VipController.php'));
        $this->assertFileDoesNotExist(base_path('app/Admin/Controllers/ChangeLevelHistoryController.php'));

        $actions = collect(Route::getRoutes()->getRoutes())->mapWithKeys(fn ($r) => [$r->uri() => ltrim($r->getActionName(), '\\')]);
        $this->assertStringStartsWith(VipController::class . '@', $actions['admin/vips']);
        $this->assertArrayNotHasKey('admin/vips-cp', $actions->all(), 'the CP levels page is the CP feature own: it comes with it, not from the levels');
        $this->assertStringStartsWith(ChangeLevelHistoryController::class . '@', $actions['admin/change-level-histories']);
        $this->assertArrayNotHasKey('admin/vips-receiver', $actions->all(), 'the standalone receiver page had no menu row and no caller');
    }

    public function test_a_closed_switch_answers_403_and_an_open_one_serves_the_page(): void
    {
        $admin = $this->superAdmin();

        $this->switch(0);
        $this->actingAs($admin, 'admin')->get('/admin/vips')->assertForbidden();
        $this->actingAs($admin, 'admin')->get('/admin/change-level-histories')->assertForbidden();

        $this->switch(1);
        $this->actingAs($admin, 'admin')->get('/admin/vips')->assertOk();
        $this->actingAs($admin, 'admin')->get('/admin/change-level-histories')->assertOk();
    }

    public function test_the_feature_declares_its_menu_and_permissions_and_the_base_seeders_no_longer_do(): void
    {
        $slots = FeatureRegistry::make()->all()['levels']['slots'];

        $keys = array_column($slots['panel_permissions'], 'key');
        foreach (['browse-level', 'edit-level', 'delete-level', 'browse-level-user-history', 'browse-level-interval', 'create-reward-level-interval', 'browse-level-rewards-history'] as $slug) {
            $this->assertContains($slug, $keys);
        }
        $this->assertSame(['Level List', 'Grant level points', 'Level Change History', 'Level Settings'], array_column($slots['panel_menu'][0]['children'], 'title'));
        $this->assertSame('Levels', $slots['panel_menu'][0]['title']);

        foreach (['database/seeders/PermissionTypeSeeder.php' => ["'key' => 'level'", "'key' => 'level-user-history'", "'key' => 'level-interval'", "'key' => 'reward-level-interval'"],
            'database/seeders/AdminMenuRebuildSeeder.php' => ["'Level List'", "'CP Levels'", "'Level Change History'", "'Work Settings'", "'title' => 'Levels'"],
            'config/portal_screens.php' => ["'vips'", "'vips-cp'", "'change-level-histories'"],
        ] as $file => $needles) {
            $code = (string) file_get_contents(base_path($file));
            foreach ($needles as $needle) {
                $this->assertStringNotContainsString($needle, $code, "{$file} still names {$needle}");
            }
        }
    }

    public function test_installing_the_panel_slots_plants_the_levels_section_and_permissions_and_a_second_run_adds_nothing(): void
    {
        DB::table('admin_menu')->whereIn('uri', ['vips', 'vips-cp', 'change-level-histories', 'settings?tab=workSettings'])->delete();
        DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Levels')->delete();
        DB::table('admin_permissions')->whereIn('slug', ['browse-level-interval', 'create-level-interval'])->delete();
        DB::table('feature_panel_rows')->where('feature_slug', 'levels')->delete();

        $manifest = FeatureRegistry::make()->all()['levels'];
        $first = (new PanelSlotsApplier())->apply($manifest, 'levels');

        $this->assertGreaterThanOrEqual(3, $first['menu']);   // the section and its leaves; the XP settings page is the last of them
        $this->assertTrue(DB::table('admin_menu')->where('uri', 'level-settings')->exists(), 'the XP settings are a page of the Levels menu');
        $this->assertTrue(DB::table('admin_menu')->where('uri', 'vips')->exists());
        $this->assertTrue(DB::table('admin_permissions')->where('slug', 'browse-level-interval')->exists());

        $second = (new PanelSlotsApplier())->apply($manifest, 'levels');
        $this->assertSame(0, $second['menu']);
        $this->assertSame(0, $second['permissions']);
    }

    public function test_no_levels_code_adds_to_the_exp_counter_and_saves_the_model(): void
    {
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('Modules/Levels'), \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $code = preg_replace('~^\s*(//|#|\*|/\*).*$~m', '', (string) file_get_contents($file->getPathname()));
            $this->assertDoesNotMatchRegularExpression('/->(total_diamond_send|total_diamond_received|total_charge_coins)\s*\+=/', $code, $file->getFilename() . ' adds to a counter on the model');
        }
    }

    public function test_the_dead_levels_ranges_endpoint_is_gone(): void
    {
        $this->assertNull(collect(Route::getRoutes()->getRoutes())->first(fn ($r) => $r->uri() === 'api/levels-ranges'));

        \Laravel\Sanctum\Sanctum::actingAs(User::factory()->create());
        $this->getJson('api/levels-ranges')->assertNotFound();
    }

    public function test_the_level_reader_names_no_gifts_class_and_reads_zero_without_the_gifts_ledger(): void
    {
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('Modules/Levels'), \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php' && ! str_contains($file->getPathname(), 'Migrations') && ! str_contains($file->getPathname(), 'Tests')) {
                $this->assertDoesNotMatchRegularExpression('/Modules.Gifts./', (string) file_get_contents($file->getPathname()), $file->getFilename() . ' names the gifts feature');
            }
        }

        DB::table('level_tiers')->where('type', 2)->delete();
        DB::table('level_tiers')->insert(['type' => 2, 'level' => 1, 'exp' => 0, 'img' => 'a.png']);
        DB::table('level_tiers')->insert(['type' => 2, 'level' => 2, 'exp' => 100, 'img' => 'b.png']);
        Cache::forget('level_tiers');
        $user = User::factory()->create();

        DB::table('users')->where('id', $user->id)->update(['total_diamond_send' => 150]);
        $this->assertSame(2, app(UserLevelReader::class)->levelOf($user->fresh(), 2), 'the stored experience is read, not the gift ledger');

        DB::table('users')->where('id', $user->id)->update(['total_diamond_send' => 0]);
        $this->assertSame(1, app(UserLevelReader::class)->levelOf($user->fresh(), 2), 'no experience: the first rung, no error');
        $this->assertSame('a.png', app(UserLevelReader::class)->badgeOf($user->fresh(), 2));
    }
}
