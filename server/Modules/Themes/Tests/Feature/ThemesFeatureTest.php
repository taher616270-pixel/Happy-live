<?php

declare(strict_types=1);

namespace Modules\Themes\Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The themes feature after the old way of choosing a look was removed (owner, 2026-11-19: "the clients take the classic one and then pick one of
 * the themes that exist, no tails behind us"): a server with no theme on tells the app an empty theme (every page draws its classic look), the
 * old picker, the three old add-ons and their settings are gone from the code, and the migration that cleans the data of a server that had them
 * deletes the rows for real after copying them whole.
 */
final class ThemesFeatureTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const MIGRATION = 'Database/Migrations/2026_11_19_100000_drop_the_legacy_look_picker.php';

    private const BACKUP = 'f_themes__legacy_backup_20261119';

    /** the names of the old way, written in pieces so that this file does not name them itself */
    private static function old(string $what): string
    {
        return match ($what) {
            '1' => 'theme' . '_1',
            '2' => 'theme' . '_2',
            '3' => 'theme' . '_3',
            'variant' => 'app_ui_' . 'variant',
            'flag' => 'is_new_' . 'theme_enabled',
            'module' => 'Theme',
            'legacy' => 'legacy_' . 'variant',
            'mico' => 'theme' . '_mico',
        };
    }

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function appCheck(): array
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/config/app-check', ['version' => '40', 'version_name' => '1.0.40', 'OS' => 'Android'])
            ->assertOk()->json();
    }

    private function admin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'themes_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'themes',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator', ['name' => 'administrator']),
            'user_id' => $id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Admin::findOrFail($id);
    }

    public function test_a_server_with_no_theme_on_tells_the_app_an_empty_theme_and_nothing_of_the_old_way(): void
    {
        // a server that still has the old settings rows (not cleaned yet) must not leak them: the config answer no longer reads them
        DB::table('settings')->updateOrInsert(['key' => self::old('variant')], ['value' => self::old('2')]);
        DB::table('settings')->updateOrInsert(['key' => self::old('flag')], ['value' => '1']);
        DB::table('settings')->where('key', 'themes_active')->delete();
        Cache::flush();

        $answer = $this->appCheck();

        $this->assertArrayNotHasKey(self::old('variant'), $answer);
        $this->assertArrayNotHasKey(self::old('flag'), $answer);
        $this->assertSame(0, $answer['theme']['id'], 'no theme on: the classic look');
        $this->assertSame([], (array) $answer['theme']['looks']);

        DB::table('settings')->whereIn('key', [self::old('variant'), self::old('flag')])->delete();
    }

    public function test_the_old_way_is_gone_from_the_code(): void
    {
        foreach (['1', '2', '3'] as $n) {
            $module = self::old('module') . $n;
            $this->assertDirectoryDoesNotExist(base_path("Modules/{$module}"), "{$module} was removed");
        }
        $this->assertFileDoesNotExist(base_path('app/Contracts/UiVariants.php'));
        $this->assertFileDoesNotExist(module_path('Themes', 'Services/VariantRegistry.php'));
        $this->assertFileDoesNotExist(module_path('Themes', 'Services/ThemeCatalog.php'));
        $this->assertFileDoesNotExist(module_path('Themes', 'Console/ConvertLegacyThemes.php'));
        $this->assertFileDoesNotExist(module_path('Themes', 'Resources/views/admin/settings.blade.php'));

        $names = '/' . implode('|', [self::old('1'), self::old('2'), self::old('3'), self::old('module') . '[123]\b', self::old('variant'), self::old('legacy'), 'UiVari' . 'ants', 'VariantReg' . 'istry', 'APP_EXTRA_UI_' . 'VARIANTS', self::old('flag'), 'ThemeCat' . 'alog', 'convert-' . 'legacy']) . '/';
        $roots = [base_path('app'), base_path('routes'), base_path('resources/views'), module_path('Themes')];
        $found = [];
        foreach ($roots as $root) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                $path = str_replace('\\', '/', $file->getPathname());
                // the history is allowed to name them: the changelog, this test, the migrations (the one that created the themes tables names the old column in a comment it can no longer change; the one that cleans the data they left), and the signed list of retired slugs
                // (reserved-slugs.json only ever grows: a slug that was used is never given to another module)
                if (! preg_match('/\.(php|json|md)$/', $path) || str_contains($path, 'CHANGELOG.md') || str_contains($path, '/Modules/Themes/Tests/')
                    || str_contains($path, '2026_11_19_100000_drop_the_legacy_look_picker') || str_contains($path, 'migrations.inventory.json') || str_contains($path, '2026_11_12_100000_create_the_themes_tables') || str_contains($path, 'app/Features/reserved-slugs.json')
                    || str_contains($path, '/Modules/Themes/signature.json') || str_contains($path, '/Modules/Themes/feature.json') || str_contains($path, '/Modules/Themes/FEATURE.md')) {
                    continue;
                }
                if (preg_match($names, (string) file_get_contents($path))) {
                    $found[] = $path;
                }
            }
        }
        $this->assertSame([], $found, 'a file names the old way of choosing a look (a theme is a name and a look per page, nothing else)');
    }

    public function test_the_panel_has_no_theme_settings_page_and_one_menu_item(): void
    {
        $manifest = json_decode((string) file_get_contents(module_path('Themes', 'feature.json')), true);
        $children = $manifest['slots']['panel_menu'][0]['children'];
        $this->assertSame(['themes'], array_column($children, 'uri'));
        $routes = array_map(fn (array $r): string => $r[1], $manifest['slots']['panel_screens'][0]['portals']['admin']);
        $this->assertNotContains('themes/settings', $routes);

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin(), 'admin')->get('/admin/themes/settings')->assertNotFound();
    }

    public function test_no_language_file_keeps_the_text_of_the_palette_check_that_was_removed_with_the_old_picker(): void
    {
        foreach (glob(base_path('resources/lang/*.json')) ?: [] as $file) {
            $this->assertStringNotContainsString('This color palette is not available', (string) file_get_contents($file), basename($file));
        }
    }

    public function test_the_permission_is_named_by_one_key_and_shows_in_both_languages(): void
    {
        $perm = json_decode((string) file_get_contents(base_path('Modules/Themes/feature.json')), true)['slots']['panel_permissions'][0];

        $this->assertArrayNotHasKey('name_ar', $perm, 'one name, no field per language');
        $this->app['translator']->addNamespace('themes', base_path('Modules/Themes/Resources/lang'));
        [$en, $ar] = \App\Support\I18n\OneTranslatedName::pair($perm['name']);
        $this->assertSame('Manage the themes', $en);
        $this->assertSame('إدارة الثيمات', $ar);
    }

    /** the cleaning migration runs on a server that still has the old rows: it copies them whole, deletes them for real, and down puts them back */
    public function test_the_cleaning_migration_deletes_the_old_rows_after_copying_them_and_down_restores_them(): void
    {
        $migration = require module_path('Themes', self::MIGRATION);
        $this->cleanUp();
        // what the themes feature keeps: its own switch row, the active theme and a theme with a look (the server may already have them: put back as found)
        $switchBefore = DB::table('app_features')->where('slug', 'themes')->first();
        $activeBefore = DB::table('settings')->where('key', 'active_theme_id')->first();
        DB::table('app_features')->updateOrInsert(['slug' => 'themes'], ['name' => 'Themes', 'name_ar' => 'x', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        try {
            DB::table('app_features')->insert(['name' => 'old add-on one', 'name_ar' => 'x', 'slug' => self::old('1'), 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('app_features')->insert(['name' => 'old add-on three', 'name_ar' => 'x', 'slug' => self::old('3'), 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('settings')->insert(['key' => self::old('variant'), 'value' => self::old('2')]);
            DB::table('settings')->insert(['key' => self::old('flag'), 'value' => '1']);
            DB::table('app_features')->insert(['name' => 'old mico add-on', 'name_ar' => 'x', 'slug' => self::old('mico'), 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
            $keptTheme = DB::table('f_themes__themes')->insertGetId(['name' => 'keep me', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('f_themes__theme_looks')->insert(['theme_id' => $keptTheme, 'point' => 'qa.page', 'look_id' => 'grid']);
            DB::table('settings')->updateOrInsert(['key' => 'active_theme_id'], ['value' => (string) $keptTheme]);
            $menu = DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 9999, 'title' => 'Theme Settings', 'icon' => 'fa-bars', 'uri' => 'themes/settings', 'created_at' => now(), 'updated_at' => now()]);
            $themeId = DB::table('f_themes__themes')->insertGetId(['name' => 'old look', 'created_at' => now(), 'updated_at' => now()]);
            if (! Schema::hasColumn('f_themes__themes', self::old('legacy'))) {
                Schema::table('f_themes__themes', fn ($t) => $t->string(self::old('legacy'), 40)->nullable());
            }
            DB::table('f_themes__themes')->where('id', $themeId)->update([self::old('legacy') => self::old('2')]);

            $migration->up();
            $migration->up(); // a second run changes nothing

            $this->assertSame(0, DB::table('app_features')->whereIn('slug', [self::old('1'), self::old('2'), self::old('3'), self::old('mico')])->count(), 'deleted, not locked');
            // the five that stay: the themes switch (open), the active theme, the theme, its look, and the table of copies that proves the old mico was kept
            $this->assertSame(1, (int) DB::table('app_features')->where('slug', 'themes')->value('status'), 'the themes switch row stays');
            $this->assertSame((string) $keptTheme, DB::table('settings')->where('key', 'active_theme_id')->value('value'), 'the active theme stays');
            $this->assertTrue(DB::table('f_themes__themes')->where(['id' => $keptTheme, 'name' => 'keep me'])->exists(), 'a theme stays');
            $this->assertSame('grid', DB::table('f_themes__theme_looks')->where(['theme_id' => $keptTheme, 'point' => 'qa.page'])->value('look_id'), 'its look stays');
            $this->assertSame(1, DB::table(self::BACKUP)->where(['source' => 'app_features', 'ref' => self::old('mico')])->count(), 'the old mico switch row was copied before it went');
            $this->assertSame(0, DB::table('settings')->whereIn('key', [self::old('variant'), self::old('flag')])->count());
            $this->assertSame(0, DB::table('admin_menu')->where('uri', 'themes/settings')->count());
            $this->assertFalse(Schema::hasColumn('f_themes__themes', self::old('legacy')));
            $copied = DB::table(self::BACKUP)->pluck('payload', 'ref', 'source');
            $this->assertSame(1, DB::table(self::BACKUP)->where(['source' => 'app_features', 'ref' => self::old('1')])->count(), 'copied once, not twice');
            $this->assertSame(['id' => $themeId, self::old('legacy') => self::old('2')], json_decode((string) DB::table(self::BACKUP)->where(['source' => 'themes.legacy_variant', 'ref' => (string) $themeId])->value('payload'), true));
            $this->assertSame(self::old('2'), json_decode((string) DB::table(self::BACKUP)->where(['source' => 'settings', 'ref' => self::old('variant')])->value('payload'), true)['value']);

            $migration->down();

            $this->assertSame([1, 0], [(int) DB::table('app_features')->where('slug', self::old('1'))->value('status'), (int) DB::table('app_features')->where('slug', self::old('3'))->value('status')]);
            $this->assertSame(self::old('2'), DB::table('settings')->where('key', self::old('variant'))->value('value'));
            $this->assertSame(1, DB::table('admin_menu')->where('uri', 'themes/settings')->count());
            $this->assertSame(self::old('2'), DB::table('f_themes__themes')->where('id', $themeId)->value(self::old('legacy')));
            $this->assertSame(1, DB::table('app_features')->where('slug', self::old('mico'))->count(), 'down puts the old mico row back');
            unset($copied, $menu);
        } finally {
            $this->cleanUp();
            DB::table('f_themes__theme_looks')->where('point', 'qa.page')->delete();
            DB::table('f_themes__themes')->where('name', 'keep me')->delete();
            $switchBefore === null
                ? DB::table('app_features')->where('slug', 'themes')->delete()
                : DB::table('app_features')->where('slug', 'themes')->update(['status' => $switchBefore->status]);
            $activeBefore === null
                ? DB::table('settings')->where('key', 'active_theme_id')->delete()
                : DB::table('settings')->where('key', 'active_theme_id')->update(['value' => $activeBefore->value]);
            Cache::flush();
        }
    }

    /** the planted rows, the table of copies and the column the test brought back: gone, so the next test starts from a cleaned server */
    private function cleanUp(): void
    {
        DB::table('app_features')->whereIn('slug', [self::old('1'), self::old('2'), self::old('3'), self::old('mico')])->delete();
        DB::table('settings')->whereIn('key', [self::old('variant'), self::old('flag')])->delete();
        DB::table('admin_menu')->where('uri', 'themes/settings')->delete();
        DB::table('f_themes__themes')->where('name', 'old look')->delete();
        if (Schema::hasColumn('f_themes__themes', self::old('legacy'))) {
            Schema::table('f_themes__themes', fn ($t) => $t->dropColumn(self::old('legacy')));
        }
        Schema::dropIfExists(self::BACKUP);
        Cache::flush();
    }
}
