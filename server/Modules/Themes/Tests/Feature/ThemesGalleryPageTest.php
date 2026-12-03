<?php

declare(strict_types=1);

namespace Modules\Themes\Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Themes\Entities\Theme;
use Modules\Themes\Services\ThemeBook;
use Modules\Themes\Services\ThemeShots;
use Tests\TestCase;

/**
 * The Themes page as a gallery (owner 11-29): "New template" opens every ready-made template with its screenshots, the ones used before are kept in their own
 * section, each page of a theme has the screenshot of its look beside it (or says there is none), and the header file shows what the app draws now.
 */
final class ThemesGalleryPageTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        \App\Support\FeatureSwitch::useManifests(null);
        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();
        // the features that declare looks are on, as on a server that sells them all; the themes page itself stays out of the list (the base is always on, as in ThemesPanelTest)
        $real = \App\Support\FeatureSwitch::manifests();
        $declaring = array_filter($real, static fn (array $m, string $slug): bool => $slug !== 'themes' && ! empty($m['slots']['theme_looks']), ARRAY_FILTER_USE_BOTH);
        foreach (array_merge(array_keys($declaring), ['themes']) as $slug) {
            \App\Models\AppFeature::updateOrCreate(['slug' => $slug], ['name' => $slug, 'status' => 1]);
            \Illuminate\Support\Facades\Cache::forget("app_feature_status_{$slug}");
        }
        \App\Support\FeatureSwitch::useManifests(fn (): array => $declaring);
        \App\Support\FeatureSwitch::flush();
        \Illuminate\Support\Facades\Cache::flush();
    }

    private function asManager(): void
    {
        $adminId = \DB::table('admin_users')->insertGetId(['email' => 'qa-tg-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA-TG-' . uniqid(), 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $roleId = \DB::table('admin_roles')->insertGetId(['name' => 'QA tg ' . uniqid(), 'slug' => 'qa-tg-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        \DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = \DB::table('admin_permissions')->where('slug', 'themes.manage')->value('id')
            ?? \DB::table('admin_permissions')->insertGetId(['name' => 'themes.manage', 'slug' => 'themes.manage', 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
        \DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::query()->findOrFail($adminId), 'admin');
    }

    public function test_the_new_template_button_opens_a_gallery_of_every_template_each_with_its_screenshots(): void
    {
        $this->asManager();
        $html = $this->get('/admin/themes')->assertOk()->getContent();

        $this->assertStringContainsString('data-modal="theme-templates"', $html);
        $this->assertStringContainsString('class="thg-gallery"', $html);
        foreach (['snapy', 'nuo', 'mico', 'classic', 'naqi', 'asri', 'zujaji'] as $key) {
            $this->assertStringContainsString('name="template" value="' . $key . '"', $html, "the gallery offers {$key}");
        }
        $this->assertStringContainsString('theme-shots/layout.bottom_bar/mico-light.webp', $html, 'a look with a golden shows it');
        $this->assertStringContainsString('theme-headers/snapy_header.webp', $html, 'V-One shows the header picture the app draws');
        $this->assertStringContainsString('No screenshot', $html, 'a look nobody photographed says so');
    }

    public function test_every_shipped_screenshot_belongs_to_a_page_and_a_look_that_exist(): void
    {
        $known = [];
        foreach (\Modules\Themes\Services\DeclaredLooks::all() as $point => $d) {
            $known[$point] = array_keys($d['looks']);
        }
        $files = glob(module_path('Themes', 'Resources/public/theme-shots') . '/*/*.webp') ?: [];
        $this->assertNotEmpty($files);
        foreach ($files as $f) {
            $point = basename(dirname($f));
            $this->assertMatchesRegularExpression('/-(light|dark)\.webp$/', basename($f));
            $look = (string) preg_replace('/-(light|dark)\.webp$/', '', basename($f));
            // a page of a feature that is off on this server declares nothing here: only the pages that are declared are checked
            if (isset($known[$point])) {
                $this->assertContains($look, $known[$point], "{$point}/{$look} is not a look of that page");
            }
        }
        $this->assertNull(ThemeShots::for('layout.bottom_bar', 'nuo'), 'no screenshot exists for it: none is invented');
    }

    public function test_the_header_shows_the_default_from_the_app_then_the_uploaded_one_with_the_way_back(): void
    {
        $this->asManager();
        Storage::fake('public');
        $theme = ThemeBook::save(null, 'V-One test', ['themes.palette' => 'snapy'], fromTemplate: true);

        $html = $this->get('/admin/themes')->assertOk()->getContent();
        $this->assertStringContainsString('Default from the app', $html);
        $this->assertStringContainsString('theme-headers/snapy_header.webp', $html);
        $this->assertStringNotContainsString('image/remove', $html, 'nothing is uploaded: there is nothing to go back from');

        ThemeBook::setImage($theme->id, 'header_image', 'all', UploadedFile::fake()->image('h.png', 40, 20));
        $html = $this->get('/admin/themes')->assertOk()->getContent();
        $this->assertStringContainsString('Uploaded', $html);
        $this->assertStringContainsString('themes/' . $theme->id . '/image/remove', $html);
    }

    public function test_themes_used_before_are_below_the_active_one_and_deleting_one_leaves_the_gallery_whole(): void
    {
        $this->asManager();
        $a = ThemeBook::save(null, 'Active one', []);
        $b = ThemeBook::save(null, 'Old one', []);
        ThemeBook::activate($a->id);

        $html = $this->get('/admin/themes')->assertOk()->getContent();
        $this->assertLessThan(strpos($html, 'Used before'), strpos($html, 'Active theme'));
        $this->assertLessThan(strpos($html, 'Old one'), strpos($html, 'Used before'));
        $this->assertStringNotContainsString('themes/' . $a->id . '/delete', $html, 'the active one has no delete button');
        $this->assertStringContainsString('themes/' . $b->id . '/delete', $html);

        $this->post('/admin/themes/' . $b->id . '/delete')->assertRedirect();
        $this->assertNull(Theme::query()->find($b->id));
        $this->get('/admin/themes')->assertOk()->assertSee('name="template" value="snapy"', false)->assertSee('name="template" value="nuo"', false);
    }

    public function test_a_template_has_a_picture_of_the_whole_app_for_the_pages_and_the_screens_share_it(): void
    {
        foreach (['classic', 'asri', 'mico', 'naqi', 'zujaji', 'nuo', 'snapy'] as $template) {
            foreach (['layout.bottom_bar', 'profile.me', 'voice_rooms.home', 'gifts.sheet', 'ranking.board', 'voice_rooms.room', 'themes.palette'] as $point) {
                $shot = ThemeShots::forTemplate($template, $point);
                $this->assertNotNull($shot, "{$template} has a picture of {$point}");
                $this->assertNotNull($shot['light']);
            }
        }
        // the ones that fix the mode to light have no dark picture; the others have both
        $this->assertNull(ThemeShots::forTemplate('nuo', 'profile.me')['dark']);
        $this->assertNotNull(ThemeShots::forTemplate('mico', 'profile.me')['dark']);
        // a page that sits inside another screen shows that screen's picture
        $this->assertSame(ThemeShots::forTemplate('mico', 'voice_rooms.room'), ThemeShots::forTemplate('mico', 'voice_rooms.comments'));
        $this->assertSame(ThemeShots::forTemplate('mico', 'voice_rooms.home'), ThemeShots::forTemplate('mico', 'voice_rooms.card'));
        $this->assertSame(ThemeShots::forTemplate('mico', 'gifts.sheet'), ThemeShots::forTemplate('mico', 'gifts.button'));
        // the picture of a template is used only where the page wears the look that template picks there
        $this->assertSame(ThemeShots::forTemplate('mico', 'layout.bottom_bar'), ThemeShots::pick('layout.bottom_bar', 'mico', 'mico'));
        $this->assertSame(ThemeShots::for('layout.bottom_bar', 'classic'), ThemeShots::pick('layout.bottom_bar', 'classic', 'mico'));
        // nothing is invented for a name that is not a template or a page
        $this->assertNull(ThemeShots::forTemplate('../x', 'layout.bottom_bar'));
        $this->assertNull(ThemeShots::forTemplate('mico', 'no.such_page'));
    }
}
