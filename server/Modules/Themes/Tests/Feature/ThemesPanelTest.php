<?php

declare(strict_types=1);

namespace Modules\Themes\Tests\Feature;

use App\Models\Admin;
use App\Models\AppFeature;
use App\Services\SettingsService;
use App\Support\FeatureSwitch;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Themes\Entities\Theme;
use Modules\Themes\Entities\ThemeImage;
use Modules\Themes\Services\ThemeBook;
use Modules\Themes\Services\ThemeTemplates;
use Tests\TestCase;

/**
 * The Themes page of the panel (nader, 11-12): an employee with themes.manage builds a theme by name, picks a look per declared page,
 * makes one active, deletes the others; whoever lacks the permission gets a 403 on every route and nothing is written.
 */
final class ThemesPanelTest extends TestCase
{
    use DatabaseTransactions;

    private const A = 'tp_prof';
    private const B = 'tp_room';

    protected function setUp(): void
    {
        parent::setUp();
        $this->declare([self::A, self::B]);
        foreach ([self::A, self::B] as $slug) {
            AppFeature::updateOrCreate(['slug' => $slug], ['name' => $slug, 'status' => 1]);
            Cache::forget("app_feature_status_{$slug}");
        }
        FeatureSwitch::flush();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        FeatureSwitch::useManifests(null);
        parent::tearDown();
    }

    /** @param list<string> $slugs */
    private function declare(array $slugs): void
    {
        $manifests = [];
        foreach ($slugs as $slug) {
            $page = $slug === self::A ? 'me' : 'home';
            $manifests[$slug] = [
                'slug' => $slug, 'module' => ucfirst($slug), 'app_switch' => $slug,
                'slots' => ['theme_looks' => [[
                    'point' => "{$slug}.{$page}", 'label' => "{$slug}::looks.{$page}",
                    'looks' => [
                        ['id' => 'classic', 'label' => "{$slug}::looks.classic", 'default' => true],
                        ['id' => 'grid', 'label' => "{$slug}::looks.grid", 'requires_looks' => $slug === self::A ? [self::B . '.home' => ['tabs']] : []],
                        ['id' => 'tabs', 'label' => "{$slug}::looks.tabs"],
                    ],
                ]]],
            ];
        }
        FeatureSwitch::useManifests(fn (): array => $manifests);
        FeatureSwitch::flush();
    }

    private function staff(array $slugs): Admin
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-th-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA-THEMES-' . uniqid(), 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = DB::table('admin_roles')->insertGetId(['name' => 'QA themes ' . uniqid(), 'slug' => 'qa-themes-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($slugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        }

        return Admin::query()->findOrFail($adminId);
    }

    private function asManager(): void
    {
        $this->actingAs($this->staff(['themes.manage']), 'admin');
    }

    public function test_the_template_drawer_shows_the_colours_beside_each_template_the_named_ones_fixed_and_the_default_the_panel_own(): void
    {
        $this->asManager();
        $page = $this->get('/admin/themes')->assertOk();

        $page->assertSee('data-theme-palette="naqi"', false);
        $page->assertSee('#0A7C76', false);
        $page->assertSee('Fixed colours of this theme', false);
        foreach (['asri', 'zujaji', 'mico'] as $key) {
            $page->assertSee('data-theme-palette="' . $key . '"', false);
        }

        $classic = ThemeTemplates::palette('classic');
        $this->assertFalse($classic['fixed'], 'the default theme has no fixed colours: it shows the colours of the panel');
        $this->assertSame(\App\Support\PanelColors::resolved()['light']['primary'], $classic['light']['primary'] ?? null);
        $page->assertSee('The panel colours (the default theme)', false);

        $naqi = ThemeTemplates::palette('naqi');
        $this->assertTrue($naqi['fixed']);
        $this->assertSame(array_keys($naqi['light']), array_keys($naqi['dark']));
        $this->assertEqualsCanonicalizing(ThemeTemplates::SHOWN_ROLES, array_keys($naqi['light']));
        $this->assertSame('#0A7C76', $naqi['light']['primary']);
    }

    public function test_the_codes_shown_beside_a_template_are_in_capitals_whatever_the_file_writes(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'palette');
        file_put_contents($file, json_encode(['light' => ['primary' => '#0a7c76', 'text' => '#10201f'], 'dark' => ['primary' => '#3ed6cc']]));
        try {
            $shown = ThemeTemplates::palette('written_in_small_letters', $file);
        } finally {
            unlink($file);
        }
        $this->assertSame('#0A7C76', $shown['light']['primary']);
        $this->assertSame('#10201F', $shown['light']['text']);
        $this->assertSame('#3ED6CC', $shown['dark']['primary']);
        $this->assertTrue($shown['fixed']);
    }

    public function test_the_page_offers_every_template_whatever_the_server(): void
    {
        $this->asManager();

        $page = $this->get('/admin/themes')->assertOk();
        foreach (['snapy', 'nuo', 'mico'] as $key) {
            $page->assertSee('name="template" value="' . $key . '"', false);
        }
    }

    public function test_a_post_of_the_nuo_or_the_snapy_template_makes_a_theme_on_any_server(): void
    {
        $this->asManager();
        $before = Theme::query()->count();

        $this->post('/admin/themes/from-template', ['template' => 'nuo'])->assertRedirect();
        $this->post('/admin/themes/from-template', ['template' => 'snapy'])->assertRedirect();

        $this->assertSame($before + 2, Theme::query()->count(), 'both templates are public');
    }

    public function test_the_panel_stores_a_good_header_file_and_refuses_a_hostile_one_through_the_route(): void
    {
        Storage::fake('public');
        $this->asManager();
        $theme = ThemeBook::save(null, 'with a header', ['themes.mode' => 'light']);
        $hostile = [
            'script.svg' => '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><script>alert(1)</script></svg>',
            'moves.svg' => '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10"><animate attributeName="x" from="0" to="5" dur="1s"/></rect></svg>',
            'link.svg' => '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10" fill="url(https://evil.example/a#g)"/></svg>',
            'expr.json' => '{"v":"5.7.4","fr":30,"ip":0,"op":30,"w":10,"h":10,"layers":[{"ty":4,"ks":{"o":{"a":0,"k":100,"x":"var $bm_rt = 1;"}}}]}',
        ];
        foreach ($hostile as $name => $content) {
            $this->post("/admin/themes/{$theme->id}/image", ['header_file' => UploadedFile::fake()->createWithContent($name, $content)])->assertRedirect();
            $this->assertSame(0, ThemeImage::query()->count(), "{$name} was stored");
            $this->assertSame([], Storage::disk('public')->allFiles(), "{$name} left a file");
        }

        $good = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10" fill="#f0f"/></svg>';
        $this->post("/admin/themes/{$theme->id}/image", ['header_file' => UploadedFile::fake()->createWithContent('ok.svg', $good)])->assertRedirect();
        $this->assertSame(1, ThemeImage::query()->count(), 'the same route keeps a good file');

        $this->post("/admin/themes/{$theme->id}/image/remove")->assertRedirect();
        $this->assertSame(0, ThemeImage::query()->count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_whoever_lacks_the_permission_gets_403_on_every_route_and_nothing_is_written(): void
    {
        $theme = ThemeBook::save(null, 'موجود', []);
        $this->actingAs($this->staff(['browse-official-messages']), 'admin');

        $this->get('/admin/themes')->assertForbidden();
        $this->post('/admin/themes', ['name' => 'x'])->assertForbidden();
        $this->post('/admin/themes/from-template', ['template' => 'naqi'])->assertForbidden();
        $this->post("/admin/themes/{$theme->id}/activate")->assertForbidden();
        $this->post('/admin/themes/deactivate')->assertForbidden();
        $this->post("/admin/themes/{$theme->id}/delete")->assertForbidden();
        $this->post("/admin/themes/{$theme->id}/image", ['header_file' => \Illuminate\Http\UploadedFile::fake()->image('a.png')])->assertForbidden();
        $this->post("/admin/themes/{$theme->id}/image/remove", ['mode' => 'light'])->assertForbidden();

        $this->assertSame(1, Theme::query()->count());
        $this->assertSame(0, (int) SettingsService::getSettingValue(ThemeBook::ACTIVE_KEY));
        $this->assertSame(0, \Modules\Themes\Entities\ThemeImage::query()->count(), 'no picture was stored');
    }

    /**
     * authorizeManager() is the controller's own guard, separate from the panel middleware (which gates by route path). The actions are
     * called directly here, so the middleware is not in the way: without the guard a staff member who lacks themes.manage would write.
     */
    public function test_every_action_refuses_by_its_own_guard_without_the_middleware(): void
    {
        $theme = ThemeBook::save(null, 'موجود', []);
        $other = ThemeBook::save(null, 'ثاني', []);
        $controller = app(\Modules\Themes\Admin\Controllers\ThemesController::class);
        $post = static fn (array $data): \Illuminate\Http\Request => \Illuminate\Http\Request::create('/x', 'POST', $data);
        $calls = [
            'page' => fn () => $controller->page(new \Encore\Admin\Layout\Content()),
            'save' => fn () => $controller->save($post(['name' => 'x'])),
            'fromTemplate' => fn () => $controller->fromTemplate($post(['template' => 'naqi'])),
            'activate' => fn () => $controller->activate($theme->id),
            'deactivate' => fn () => $controller->deactivate(),
            'delete' => fn () => $controller->delete($other->id),
            'image' => fn () => $controller->image(\Illuminate\Http\Request::create('/x', 'POST', [], [], ['header_file' => \Illuminate\Http\UploadedFile::fake()->image('a.png')]), $theme->id),
            'removeImage' => fn () => $controller->removeImage($post(['mode' => 'light']), $theme->id),
        ];

        $this->actingAs($this->staff(['browse-official-messages']), 'admin');
        foreach ($calls as $name => $call) {
            try {
                $call();
                $this->fail("{$name}: a staff member without themes.manage got through the controller guard");
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(403, $e->getStatusCode(), $name);
            }
        }
        $this->assertSame(2, Theme::query()->count(), 'nothing deleted or created');
        $this->assertSame(0, (int) SettingsService::getSettingValue(ThemeBook::ACTIVE_KEY), 'nothing activated');

        // the guard lets the permission holder through (so the refusals above are the permission, not a broken call)
        $this->actingAs($this->staff(['themes.manage']), 'admin');
        $controller->activate($theme->id);
        $this->assertSame($theme->id, (int) SettingsService::getSettingValue(ThemeBook::ACTIVE_KEY));
        $controller->delete($other->id);
        $this->assertSame(1, Theme::query()->count());
    }

    public function test_the_page_lists_the_pages_the_features_declare_grouped_by_feature(): void
    {
        $this->asManager();
        $theme = ThemeBook::save(null, 'عصري', [self::A . '.me' => 'tabs']);

        $this->get('/admin/themes')->assertOk()
            ->assertSee('عصري')
            ->assertSee(self::A . '::looks.me', false)
            ->assertSee(self::B . '::looks.home', false)
            ->assertSee('name="looks[' . self::A . '.me]"', false)
            ->assertSee('value="tabs" selected', false);
        $this->assertSame('tabs', $theme->looks()->value('look_id'));
    }

    public function test_a_theme_is_created_edited_and_a_page_left_on_default_is_not_stored(): void
    {
        $this->asManager();

        $this->post('/admin/themes', ['name' => '  عصري  ', 'looks' => [self::A . '.me' => 'grid', self::B . '.home' => '']])->assertRedirect();
        $theme = Theme::query()->sole();
        $this->assertSame('عصري', $theme->name);
        $this->assertSame([self::A . '.me' => 'grid'], $theme->looks()->pluck('look_id', 'point')->all(), 'the page left on Default has no row');

        $this->post('/admin/themes', ['id' => $theme->id, 'name' => 'عصري ٢', 'looks' => [self::B . '.home' => 'tabs']])->assertRedirect();
        $theme->refresh();
        $this->assertSame('عصري ٢', $theme->name);
        $this->assertSame([self::B . '.home' => 'tabs'], $theme->looks()->pluck('look_id', 'point')->all(), 'the page no longer picked goes back to its default');
        $this->assertSame(1, Theme::query()->count());
    }

    public function test_a_forged_post_cannot_store_a_look_nobody_declares_or_an_empty_name(): void
    {
        $this->asManager();

        $this->post('/admin/themes', ['name' => 'x', 'looks' => [self::A . '.me' => 'nope']])->assertSessionHasErrors('looks');
        $this->post('/admin/themes', ['name' => 'x', 'looks' => ['ghost.page' => 'classic']])->assertSessionHasErrors('looks');
        $this->post('/admin/themes', ['name' => '', 'looks' => []])->assertSessionHasErrors('name');
        $this->post('/admin/themes', ['name' => str_repeat('a', 121)])->assertSessionHasErrors('name');
        $this->assertSame(0, Theme::query()->count());
    }

    public function test_a_theme_is_made_active_turned_off_and_the_active_one_cannot_be_deleted(): void
    {
        $this->asManager();
        $a = ThemeBook::save(null, 'عصري', []);
        $b = ThemeBook::save(null, 'نقي', []);

        $this->post("/admin/themes/{$a->id}/activate")->assertRedirect();
        $this->assertSame($a->id, (int) SettingsService::getSettingValue(ThemeBook::ACTIVE_KEY));
        $this->get('/admin/themes')->assertOk()->assertSee('The app is wearing the theme marked as active.');

        $this->post("/admin/themes/{$a->id}/delete")->assertRedirect();
        $this->assertSame(2, Theme::query()->count(), 'the active theme survives its delete');
        $this->post("/admin/themes/{$b->id}/delete")->assertRedirect();
        $this->assertSame(1, Theme::query()->count());

        $this->post('/admin/themes/deactivate')->assertRedirect();
        $this->assertSame(0, (int) SettingsService::getSettingValue(ThemeBook::ACTIVE_KEY));
        $this->get('/admin/themes')->assertOk()->assertSee('No theme is on: every page draws its own look.');
        $this->post("/admin/themes/{$a->id}/delete")->assertRedirect();
        $this->assertSame(0, Theme::query()->count());
        $this->post('/admin/themes/999999/activate')->assertNotFound();
    }

    public function test_a_template_makes_a_named_theme_and_leaves_out_the_pages_no_feature_declares(): void
    {
        $this->asManager();

        $this->post('/admin/themes/from-template', ['template' => 'naqi'])->assertRedirect();
        $theme = Theme::query()->sole();
        $this->assertSame('نقي', $theme->name);
        $this->assertSame(['layout.bottom_bar' => 'icons_only', 'layout.shell' => 'party', 'profile.me' => 'header_art', 'themes.palette' => 'naqi'], $theme->looks()->pluck('look_id', 'point')->all(), 'only the pages the app itself declares is in the template: the test features declare none of the others');

        $this->post('/admin/themes/from-template', ['template' => 'no_such_template'])->assertNotFound();
        $this->post('/admin/themes/from-template', [])->assertSessionHasErrors('template');
        $this->assertSame(1, Theme::query()->count());
    }

    public function test_a_look_that_is_no_longer_offered_and_an_untested_mix_are_warned_about(): void
    {
        $this->asManager();
        ThemeBook::save(null, 'مخلوط', [self::A . '.me' => 'grid', self::B . '.home' => 'tabs']);
        $this->get('/admin/themes')->assertOk()->assertDontSee('is no longer offered', false)->assertDontSee('This mix was not tested.');

        ThemeBook::save(Theme::query()->value('id'), 'مخلوط', [self::A . '.me' => 'grid']);
        $this->get('/admin/themes')->assertOk()->assertSee('This mix was not tested.');

        ThemeBook::save(Theme::query()->value('id'), 'مخلوط', [self::A . '.me' => 'grid', self::B . '.home' => 'tabs']);
        AppFeature::updateOrCreate(['slug' => self::B], ['name' => self::B, 'status' => 0]);
        Cache::forget('app_feature_status_' . self::B);
        FeatureSwitch::flush();
        $this->get('/admin/themes')->assertOk()->assertSee('is no longer offered', false);
    }

    public function test_a_look_with_a_preview_shows_its_picture_under_public_and_a_look_without_one_shows_none(): void
    {
        $this->asManager();
        $manifests = [self::A => [
            'slug' => self::A, 'module' => 'TpProf', 'app_switch' => self::A,
            'slots' => ['theme_looks' => [[
                'point' => self::A . '.me', 'label' => self::A . '::looks.me',
                'looks' => [
                    ['id' => 'classic', 'label' => self::A . '::looks.classic', 'default' => true],
                    ['id' => 'grid', 'label' => self::A . '::looks.grid', 'preview' => 'looks/tp_prof/me_grid.webp'],
                ],
            ]]],
        ]];
        \App\Support\FeatureSwitch::useManifests(fn (): array => $manifests);
        \App\Support\FeatureSwitch::flush();

        $html = $this->get('/admin/themes')->assertOk()->getContent();
        $this->assertStringContainsString('src="' . asset('looks/tp_prof/me_grid.webp') . '"', $html, 'the picture of the look is drawn from the public folder');
        $this->assertSame(1, substr_count($html, 'src="' . asset('looks/tp_prof/me_grid.webp') . '"'), 'once: the look without a preview draws no picture');
    }

    public function test_with_no_feature_declaring_looks_the_app_own_pages_are_still_offered(): void
    {
        $this->asManager();
        $this->declare([]);

        $this->get('/admin/themes')->assertOk()->assertDontSee('No feature offers looks yet')->assertSee('Bottom navigation bar')->assertSee('data-drawer="theme-new"', false);
    }

    public function test_with_no_page_declared_at_all_the_page_says_so_and_offers_no_new_theme(): void
    {
        $this->asManager();
        $this->declare([]);
        $file = module_path('Themes', 'Resources/base_looks.json');
        $original = (string) file_get_contents($file);
        file_put_contents($file, '[]');
        try {
            $this->get('/admin/themes')->assertOk()->assertSee('No feature offers looks yet')->assertDontSee('data-drawer="theme-new"', false);
        } finally {
            file_put_contents($file, $original);
        }
    }
}
