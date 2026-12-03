<?php

declare(strict_types=1);

namespace Modules\Themes\Tests\Feature;

use App\Models\Admin;
use App\Models\AppFeature;
use App\Support\FeatureSwitch;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Themes\Entities\Theme;
use Modules\Themes\Entities\ThemeImage;
use Modules\Themes\Services\ThemeBook;
use Tests\TestCase;

/**
 * The "Bottom bar file" of a theme (owner 2026-11-29): the same field as the header file, in the same table (`navbar_image` slot), with the same kinds and checks. The panel stores it,
 * the app's answer carries it under `images.navbar_image`, and it never touches the header file (nor the other way round).
 */
final class ThemesNavbarFileTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        AppFeature::updateOrCreate(['slug' => 'themes'], ['name' => 'themes', 'status' => 1]);
        Cache::forget('app_feature_status_themes');
        FeatureSwitch::flush();
        Cache::flush();
        Storage::fake('public');
    }

    private function theme(): Theme
    {
        $theme = ThemeBook::save(null, 'with a bar', ['themes.mode' => 'light']);
        ThemeBook::activate($theme->id);

        return $theme;
    }

    private function file(string $name, string $content): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    private function asManager(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-nav-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA-NAV-' . uniqid(), 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = DB::table('admin_roles')->insertGetId(['name' => 'QA nav ' . uniqid(), 'slug' => 'qa-nav-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->where('slug', 'themes.manage')->value('id')
            ?? DB::table('admin_permissions')->insertGetId(['name' => 'themes.manage', 'slug' => 'themes.manage', 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::query()->findOrFail($adminId), 'admin');
    }

    private function lottie(): string
    {
        return json_encode(['v' => '5.7.4', 'fr' => 30, 'ip' => 0, 'op' => 60, 'w' => 750, 'h' => 150, 'layers' => [['ty' => 4, 'nm' => 'bar']]]);
    }

    public function test_the_answer_carries_the_bottom_bar_file_for_both_looks_and_none_before_one_is_uploaded(): void
    {
        $theme = $this->theme();
        $this->assertEquals((object) [], ThemeBook::answer()['images']);

        ThemeBook::setImage($theme->id, 'navbar_image', 'all', UploadedFile::fake()->image('bar.png', 750, 150));

        $images = (array) ThemeBook::answer()['images'];
        $this->assertSame(['navbar_image'], array_keys($images), 'a bar file does not make a header file');
        $this->assertEqualsCanonicalizing(['light', 'dark'], array_keys($images['navbar_image']));
        $this->assertSame($images['navbar_image']['light'], $images['navbar_image']['dark']);
        $this->assertStringContainsString("themes/{$theme->id}/navbar_image-all-", $images['navbar_image']['light']);
        $this->assertSame('navbar_image', ThemeImage::query()->value('slot'), 'the header file own table, its own slot');
    }

    public function test_it_takes_the_same_kinds_as_the_header_file_and_replaces_its_own_old_file(): void
    {
        $theme = $this->theme();
        ThemeBook::setImage($theme->id, 'navbar_image', 'all', $this->file('a.json', $this->lottie()));
        $this->assertStringEndsWith('.json', (string) ThemeImage::query()->value('path'), 'a Lottie');
        ThemeBook::setImage($theme->id, 'navbar_image', 'all', $this->file('b.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10" fill="#609"/></svg>'));
        $this->assertSame(1, ThemeImage::query()->count());
        $this->assertCount(1, Storage::disk('public')->allFiles(), 'the old file went');
        ThemeBook::setImage($theme->id, 'navbar_image', 'all', UploadedFile::fake()->image('c.webp', 750, 150));
        $this->assertStringEndsWith('.webp', (string) ThemeImage::query()->value('path'));
        $this->assertCount(1, Storage::disk('public')->allFiles());
    }

    public function test_the_header_checks_apply_to_the_bottom_bar_file_too(): void
    {
        $theme = $this->theme();
        $hostile = [
            'script.svg' => '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><script>alert(1)</script></svg>',
            'moves.svg' => '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10"><animate attributeName="x" from="0" to="5" dur="1s"/></rect></svg>',
            'expr.json' => '{"v":"5.7.4","fr":30,"ip":0,"op":30,"w":10,"h":10,"layers":[{"ty":4,"ks":{"o":{"a":0,"k":100,"x":"var $bm_rt = 1;"}}}]}',
        ];
        foreach ($hostile as $name => $content) {
            try {
                ThemeBook::setImage($theme->id, 'navbar_image', 'all', $this->file($name, $content));
                $this->fail("{$name} was accepted");
            } catch (ValidationException) {
            }
        }
        $this->assertSame(0, ThemeImage::query()->count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_the_header_file_and_the_bottom_bar_file_are_independent(): void
    {
        $theme = $this->theme();
        ThemeBook::setImage($theme->id, 'header_image', 'all', UploadedFile::fake()->image('h.png', 600, 300));
        ThemeBook::setImage($theme->id, 'navbar_image', 'all', UploadedFile::fake()->image('n.png', 750, 150));
        $this->assertSame(2, ThemeImage::query()->count());

        ThemeBook::removeNavbarFile($theme->id);
        $images = (array) ThemeBook::answer()['images'];
        $this->assertSame(['header_image'], array_keys($images), 'removing the bar left the header');
        $this->assertCount(1, Storage::disk('public')->allFiles());

        ThemeBook::setImage($theme->id, 'navbar_image', 'all', UploadedFile::fake()->image('n.png', 750, 150));
        ThemeBook::removeHeaderFile($theme->id);
        $this->assertSame(['navbar_image'], array_keys((array) ThemeBook::answer()['images']), 'removing the header left the bar');
    }

    public function test_deleting_the_theme_takes_the_bar_file_with_it(): void
    {
        $theme = ThemeBook::save(null, 'to go', ['themes.mode' => 'light']);
        ThemeBook::setImage($theme->id, 'navbar_image', 'all', UploadedFile::fake()->image('n.png', 750, 150));
        ThemeBook::delete($theme->id);
        $this->assertSame(0, ThemeImage::query()->count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_the_panel_routes_store_show_and_remove_the_bar_file_and_refuse_a_hostile_one(): void
    {
        $this->asManager();
        $theme = ThemeBook::save(null, 'panel bar', ['themes.mode' => 'light']);

        $this->post("/admin/themes/{$theme->id}/navbar", ['navbar_file' => $this->file('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>1</script></svg>')])->assertRedirect();
        $this->assertSame(0, ThemeImage::query()->count(), 'a hostile file was stored');

        $this->post("/admin/themes/{$theme->id}/navbar", ['navbar_file' => UploadedFile::fake()->image('bar.png', 750, 150)])->assertRedirect();
        $this->assertSame(['navbar_image'], ThemeImage::query()->pluck('slot')->all());

        $page = $this->get('/admin/themes')->assertOk();
        $page->assertSee('theme-navbar-' . $theme->id, false);
        $page->assertSee('name="navbar_file"', false);
        $page->assertSee("themes/{$theme->id}/navbar/remove", false);

        $this->post("/admin/themes/{$theme->id}/navbar/remove")->assertRedirect();
        $this->assertSame(0, ThemeImage::query()->count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_whoever_lacks_the_permission_gets_403_on_the_bar_routes(): void
    {
        $theme = ThemeBook::save(null, 'closed', []);
        $adminId = DB::table('admin_users')->insertGetId(['email' => 'qa-nav2-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA-NAV2', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::query()->findOrFail($adminId), 'admin');

        $this->post("/admin/themes/{$theme->id}/navbar", ['navbar_file' => UploadedFile::fake()->image('a.png')])->assertForbidden();
        $this->post("/admin/themes/{$theme->id}/navbar/remove")->assertForbidden();
        $this->assertSame(0, ThemeImage::query()->count());
    }
}
