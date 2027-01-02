<?php

declare(strict_types=1);

namespace Modules\Targets\Tests\Feature\Targets;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The target settings page is the Targets feature's - its controller, its views and words, its screen, its
 * menu row and its permission (the same name, agencies.browse-target-settings). The migration moves the agencies' records of the menu
 * row and the permission to Targets, refuses a record a third feature owns, and gives them back on down().
 */
final class TargetSettingsPageIsTheTargetsTest extends TestCase
{
    private const MIGRATION = 'Modules/Targets/Database/Migrations/2026_11_18_100000_the_target_settings_page_is_the_targets_features.php';

    public function test_the_page_its_views_its_words_and_its_manifest_entries_are_the_targets(): void
    {
        $route = collect(Route::getRoutes()->getRoutes())->first(fn ($r) => $r->uri() === 'admin/agency-target-settings' && in_array('GET', $r->methods(), true));
        $this->assertNotNull($route, 'the page is routed');
        $this->assertSame(\Modules\Targets\Http\Controllers\Admin\AgencyTargetSettingsController::class, ltrim((string) $route->getControllerClass(), '\\'));
        $this->assertFileDoesNotExist(base_path('Modules/AgencyApp/Http/Controllers/Admin/AgencyTargetSettingsController.php'));

        $this->assertTrue(view()->exists('targets::agency_target_settings'));
        $this->assertTrue(view()->exists('targets::partials.agency_target_level_row'));
        $this->assertFalse(view()->exists('agencyapp::agency_target_settings'));

        $words = fn (string $module, string $lang) => json_decode((string) file_get_contents(base_path("Modules/{$module}/Resources/lang/{$lang}.json")), true);
        foreach (['en', 'ar'] as $lang) {
            $this->assertArrayHasKey('agency_target_settings_levels_title', $words('Targets', $lang));
            $this->assertArrayNotHasKey('agency_target_settings_levels_title', $words('AgencyApp', $lang));
            $this->assertArrayHasKey('agency_target_settings_title', $words('AgencyApp', $lang), 'the title stays: the old target page and a middleware say it');
        }
        $this->assertNotSame('agency_target_settings_levels_title', __('agency_target_settings_levels_title'), 'the moved words are read');

        $agencies = json_decode((string) file_get_contents(base_path('Modules/AgencyApp/feature.json')), true);
        $targets = json_decode((string) file_get_contents(base_path('Modules/Targets/feature.json')), true);
        $screens = fn (array $m) => array_column($m['slots']['panel_screens'] ?? [], 'id');
        $permissions = fn (array $m) => array_column($m['slots']['panel_permissions'] ?? [], 'key');
        $leaves = fn (array $m) => array_merge(...array_map(fn ($s) => array_column($s['children'] ?? [], 'uri'), $m['slots']['panel_menu'] ?? []));
        $this->assertContains('admin-agency-target-settings', $screens($targets));
        $this->assertNotContains('admin-agency-target-settings', $screens($agencies));
        $this->assertContains('agencies.browse-target-settings', $permissions($targets));
        $this->assertNotContains('agencies.browse-target-settings', $permissions($agencies));
        $this->assertContains('agency-target-settings', $leaves($targets));
        $this->assertNotContains('agency-target-settings', $leaves($agencies));

        // A level's delete permission is the Targets' (HandleActionRegistry 'target'); the old resource gate's four are retired
        $this->assertContains('delete-target', $permissions($targets));
        foreach (['browse-target', 'create-target', 'edit-target', 'show-target', 'delete-target'] as $slug) {
            $this->assertNotContains($slug, $permissions($agencies), "{$slug} left the agencies' manifest");
        }
        $retired = \App\Support\FeatureRegistrations::retiredPermissionSlugs();
        foreach (['browse-target', 'create-target', 'edit-target', 'show-target'] as $slug) {
            $this->assertContains($slug, $retired, "{$slug} is retired");
        }
        $this->assertNotContains('delete-target', $retired);
    }

    /** TargetController, its grid, its Confirm and its pending edits are gone; only its URL is left, and it lands on the page */
    public function test_the_old_target_controller_is_gone_and_its_url_lands_on_the_page(): void
    {
        $this->assertFileDoesNotExist(base_path('Modules/AgencyApp/Http/Controllers/Admin/TargetController.php'));
        $this->assertFalse(class_exists('Modules\\AgencyApp\\Http\\Controllers\\Admin\\TargetController'));

        $routes = collect(Route::getRoutes()->getRoutes())->map(fn ($r) => implode('|', array_diff($r->methods(), ['HEAD'])) . ' ' . $r->uri())->all();
        foreach (['admin/targets-confirm', 'admin/targets-discard-pending-edits', 'admin/targets/{target}', 'admin/targets/create', 'admin/targets/{target}/edit'] as $gone) {
            $this->assertEmpty(array_filter($routes, fn ($r) => str_ends_with($r, ' ' . $gone)), "{$gone} is still routed");
        }
        $this->assertContains('GET admin/targets', $routes, 'the old URL is kept');
        $this->assertNotContains('POST admin/targets', $routes, 'no tier is written through the old URL');
    }

    public function test_the_migration_moves_the_agencies_records_and_down_gives_them_back(): void
    {
        $migration = require base_path(self::MIGRATION);
        $rows = fn () => DB::table('feature_panel_rows')->whereIn('ref_key', ['agencies.browse-target-settings', 'agency-target-settings', 'delete-target'])
            ->get(['feature_slug', 'kind', 'ref_key'])->map(fn ($r) => "{$r->feature_slug}:{$r->kind}:{$r->ref_key}")->sort()->values()->all();
        DB::table('feature_panel_rows')->whereIn('ref_key', ['agencies.browse-target-settings', 'agency-target-settings', 'delete-target'])->delete();
        DB::table('feature_panel_rows')->insert([
            ['feature_slug' => 'agencies', 'kind' => 'permission', 'ref_key' => 'agencies.browse-target-settings', 'ref_id' => 991, 'created_at' => now()],
            ['feature_slug' => 'agencies', 'kind' => 'menu', 'ref_key' => 'agency-target-settings', 'ref_id' => 992, 'created_at' => now()],
            ['feature_slug' => 'agencies', 'kind' => 'permission', 'ref_key' => 'delete-target', 'ref_id' => 993, 'created_at' => now()],
        ]);
        $other = DB::table('feature_panel_rows')->where('feature_slug', 'agencies')->whereNotIn('ref_key', ['agencies.browse-target-settings', 'agency-target-settings', 'delete-target'])->count();

        $migration->up();
        $this->assertSame(['targets:menu:agency-target-settings', 'targets:permission:agencies.browse-target-settings', 'targets:permission:delete-target'], $rows());
        $this->assertSame(992, (int) DB::table('feature_panel_rows')->where(['kind' => 'menu', 'ref_key' => 'agency-target-settings'])->value('ref_id'), 'the record is moved, not remade');
        $this->assertSame($other, DB::table('feature_panel_rows')->where('feature_slug', 'agencies')->whereNotIn('ref_key', ['agencies.browse-target-settings', 'agency-target-settings', 'delete-target'])->count(), 'no other record of the agencies moved');

        $migration->up();
        $this->assertSame(['targets:menu:agency-target-settings', 'targets:permission:agencies.browse-target-settings', 'targets:permission:delete-target'], $rows(), 'twice is once');

        $migration->down();
        $this->assertSame(['agencies:menu:agency-target-settings', 'agencies:permission:agencies.browse-target-settings', 'agencies:permission:delete-target'], $rows());
    }

    public function test_a_record_a_third_feature_owns_stops_the_migration(): void
    {
        $migration = require base_path(self::MIGRATION);
        DB::table('feature_panel_rows')->whereIn('ref_key', ['agencies.browse-target-settings', 'agency-target-settings', 'delete-target'])->delete();
        DB::table('feature_panel_rows')->insert([
            ['feature_slug' => 'agencies', 'kind' => 'permission', 'ref_key' => 'agencies.browse-target-settings', 'ref_id' => 991, 'created_at' => now()],
            ['feature_slug' => 'bd', 'kind' => 'menu', 'ref_key' => 'agency-target-settings', 'ref_id' => 992, 'created_at' => now()],
        ]);

        try {
            $migration->up();
            $this->fail('a third owner must stop the move');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString("menu 'agency-target-settings' is recorded for bd", $e->getMessage());
        }
        $this->assertSame('agencies', DB::table('feature_panel_rows')->where(['kind' => 'permission', 'ref_key' => 'agencies.browse-target-settings'])->value('feature_slug'), 'nothing moved: one transaction');
    }
}
