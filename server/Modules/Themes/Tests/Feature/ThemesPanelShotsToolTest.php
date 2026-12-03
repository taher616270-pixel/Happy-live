<?php

declare(strict_types=1);

namespace Modules\Themes\Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\Themes\Entities\Theme;
use Modules\Themes\Services\ThemeBook;
use Tests\TestCase;

/**
 * Not a regression test: a SCREENSHOT TOOL for the Market. Seeds the Themes page (an active theme and two used before) inside the test transaction, with an Arabic staff name, and prints the
 * HTML of the page and of the page with the template gallery open between @@@HTML:<name>@@@ and @@@END@@@ for the renderer on the server. Does nothing unless PANEL_SHOTS is set.
 */
final class ThemesPanelShotsToolTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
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

    protected function tearDown(): void
    {
        \App\Support\FeatureSwitch::useManifests(null);
        parent::tearDown();
    }

    public function test_dump_the_themes_page(): void
    {
        if (getenv('PANEL_SHOTS') === false) {
            $this->markTestSkipped('screenshot tool');
        }
        $adminId = \DB::table('admin_users')->insertGetId(['email' => 'shots-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'منى السيد', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $roleId = \DB::table('admin_roles')->insertGetId(['name' => 'مدير الثيمات', 'slug' => 'shots-themes-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        \DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = \DB::table('admin_permissions')->where('slug', 'themes.manage')->value('id')
            ?? \DB::table('admin_permissions')->insertGetId(['name' => 'themes.manage', 'slug' => 'themes.manage', 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
        \DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::query()->findOrFail($adminId), 'admin');

        foreach (['snapy', 'nuo', 'mico'] as $template) {
            $this->post('/admin/themes/from-template', ['template' => $template]);
        }
        $ids = Theme::query()->orderBy('id')->pluck('id')->all();
        \DB::table('f_themes__themes')->where('id', $ids[0])->update(['name' => 'V-One']);
        \DB::table('f_themes__themes')->where('id', $ids[1])->update(['name' => 'Naddy Star']);
        \DB::table('f_themes__themes')->where('id', $ids[2])->update(['name' => 'ميكو']);
        ThemeBook::activate((int) $ids[0]);

        $html = $this->get('/admin/themes?locale=ar')->assertOk()->getContent();
        fwrite(STDOUT, "\n@@@HTML:themes@@@\n" . $html . "\n@@@END@@@\n");

        $tag = '<div id="theme-templates" role="dialog" aria-modal="true" aria-labelledby="theme-templates-title" hidden="hidden" class="pnl-modal pnl-modal--lg">';
        $open = str_replace($tag, str_replace(['hidden="hidden" ', 'pnl-modal--lg'], ['', 'pnl-modal--lg is-open'], $tag), $html);
        fwrite(STDOUT, "\n@@@HTML:themes-gallery@@@\n" . $open . "\n@@@END@@@\n");
        $this->assertTrue(true);
    }
}
