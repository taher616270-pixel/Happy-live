<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature;

use App\Admin\Support\PanelSlots;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Levels\Admin\Controllers\LevelSettingsController;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The «Work Settings» tab of the settings page (the XP rates and the level-curve generator) is the levels' own: its view, its save
 * actions, its words and its routes are in Modules/Levels, the tab is registered through the settings.section slot, and the base
 * keeps no trace of it.
 */
final class LevelsWorkSettingsTabIsTheFeaturesOwnTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const WORDS = ['Level curve generator', 'Curve preview', 'XP conversion rates', 'Save conversion rates', 'Apply to levels', 'Number of levels', 'XP of first level', 'Preview failed'];

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('app_features')->updateOrInsert(['slug' => 'levels'], ['name' => 'levels', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Cache::forget('app_feature_status_levels');
    }

    protected function tearDown(): void
    {
        Cache::forget('app_feature_status_levels');
        parent::tearDown();
    }

    private function admin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId(['email' => 'lw-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'lw', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::findOrFail($id);
    }

    private function send(string $uri, array $data)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($this->admin(), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
            ->post($uri, $data + ['_token' => csrf_token()]);
    }

    private function config(string $name): ?string
    {
        return DB::table('configs')->where('name', $name)->value('value');
    }

    public function test_the_base_keeps_no_trace_of_the_tab(): void
    {
        $this->assertFileDoesNotExist(base_path('resources/views/admin/settings/work.blade.php'));
        $this->assertFileExists(base_path('Modules/Levels/Resources/views/admin/settings/work.blade.php'));

        // the Public module whose UpgradeLevelController held curvePreview/curveApply/rebuildExpPercentages/tailConflictInfo is gone
        $this->assertDirectoryDoesNotExist(base_path('Modules/Public'));

        $settings = file_get_contents(base_path('resources/views/admin/settings_new.blade.php')) . file_get_contents(base_path('resources/views/admin/settings/js/settings_js.blade.php'));
        foreach (['workSettings', 'admin.settings.work', 'showInnerContent', 'inner-tab-content'] as $word) {
            $this->assertStringNotContainsString($word, $settings, $word);
        }

        $routes = file_get_contents(base_path('config/portal_screens.php'));
        $this->assertStringNotContainsString('level-curve', $routes);

        foreach (glob(resource_path('lang/*.json')) as $file) {
            $keys = array_keys(json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR));
            $this->assertSame([], array_values(array_intersect(self::WORDS, $keys)), basename($file));
        }
    }

    public function test_the_features_own_language_files_are_read(): void
    {
        $read = 0;
        foreach (glob(base_path('Modules/Levels/Resources/lang/*.json')) as $file) {
            $own = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            $this->assertNotSame([], $own, $file);
            $locale = basename($file, '.json');
            $others = [];
            foreach (glob(base_path("Modules/*/Resources/lang/{$locale}.json")) as $other) {
                if (!str_contains(str_replace(DIRECTORY_SEPARATOR, '/', $other), 'Modules/Levels/')) {
                    foreach (json_decode(file_get_contents($other), true) ?: [] as $k => $t) {
                        $others[$k][] = $t;
                    }
                }
            }
            foreach ($own as $key => $text) {
                if (array_diff($others[$key] ?? [], [$text]) !== []) {
                    continue; // another feature words the same key differently and is loaded after this one: its text wins, not a fault of this file
                }
                $this->assertSame($text, trans($key, [], basename($file, '.json')), basename($file) . ' / ' . $key);
                $read++;
            }
        }
        $this->assertGreaterThan(100, $read);
    }

    public function test_the_xp_settings_are_a_page_of_the_levels_menu_not_a_tab_of_the_general_settings(): void
    {
        $this->assertArrayNotHasKey('work', PanelSlots::all('settings.section'), 'the general settings carry no Levels tab');

        $this->app['auth']->forgetGuards();
        $page = $this->actingAs($this->admin(), 'admin')->get('/admin/level-settings')->assertOk()->getContent();
        $this->assertStringContainsString('id="workSettings"', $page);
        $this->assertStringContainsString(route('admin.level-exp-sources'), $page);
        $this->assertStringContainsString(__('Level Settings'), $page);

        $this->app['auth']->forgetGuards();
        $general = $this->actingAs($this->admin(), 'admin')->get('/admin/settings?tab=workSettings')->getContent();
        $this->assertStringNotContainsString('id="workSettings"', $general);
        $this->assertStringNotContainsString('data-section="workSettings"', $general);
        $this->assertStringNotContainsString(route('admin.level-exp-sources'), $general);
    }

    public function test_the_page_is_the_last_item_of_the_levels_section_and_its_words_are_arabic_and_english(): void
    {
        $children = json_decode((string) file_get_contents(base_path('Modules/Levels/feature.json')), true)['slots']['panel_menu'][0]['children'];
        $last = end($children);
        $this->assertSame('level-settings', $last['uri']);
        $this->assertSame('edit-ovip-settings', $last['permission']);
        $this->assertTrue(\App\Features\PanelSettingsLast::isSettings($last['title'], $last['uri']));

        $en = json_decode((string) file_get_contents(base_path('Modules/Levels/Resources/lang/en.json')), true);
        $ar = json_decode((string) file_get_contents(base_path('Modules/Levels/Resources/lang/ar.json')), true);
        $this->assertNotEmpty($en['Level Settings'] ?? '');
        $this->assertNotEmpty($ar['Level Settings'] ?? '');
        $this->assertNotSame($en['Level Settings'], $ar['Level Settings']);

        // planted on a server that has the Levels section already: it lands after the other leaves and the section ends with it
        DB::table('admin_menu')->where('uri', 'level-settings')->delete();
        $new = (new \App\Features\PanelSlotsApplier())->apply(\App\Features\FeatureRegistry::make()->all()['levels'], 'levels', true);
        $section = DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Levels')->value('id');
        $leaves = DB::table('admin_menu')->where('parent_id', $section)->orderBy('order')->orderBy('id')->pluck('uri')->all();
        $this->assertSame('level-settings', end($leaves));
    }

    public function test_a_save_comes_back_to_the_levels_page(): void
    {
        $response = $this->send('/admin/level-exp-rates', ['exp_charge_percentage' => '2']);
        $this->assertStringEndsWith('/level-settings', (string) $response->headers->get('Location') ?: (string) $response->getTargetUrl());
    }

    public function test_the_xp_rates_are_saved_by_the_feature_and_the_snapshot_is_rebuilt(): void
    {
        Cache::put('exp_percentages', ['stale' => 1], 600);

        $response = $this->send('/admin/level-exp-rates', [
            'exp_charge_percentage' => '3.5',
            'current_tab' => 'workSettings',
        ]);

        $this->assertLessThan(400, $response->getStatusCode());
        $this->assertSame('3.5', $this->config('exp_charge_percentage'));
        $this->assertFalse(DB::table('configs')->where('name', 'current_tab')->exists());
        $this->assertSame(3.5, (float) Cache::get('exp_percentages')['exp_charge_percentage']);
    }

    public function test_a_key_the_tab_does_not_own_stops_the_whole_save(): void
    {
        DB::table('configs')->updateOrInsert(['name' => 'exp_charge_percentage'], ['value' => '5']);
        $name = 'lw_foreign_' . uniqid();

        foreach ([$name, 'buy_aristocracy', 'enable_vip_auto', 'exp_cp_percentage'] as $foreign) {
            $response = $this->send('/admin/level-exp-rates', ['exp_charge_percentage' => '9', $foreign => '1']);
            $this->assertSame(422, $response->getStatusCode(), $foreign);
        }

        $this->assertSame('5', $this->config('exp_charge_percentage'));
        $this->assertFalse(DB::table('configs')->where('name', $name)->exists());
    }

    /** @dataProvider badRates */
    public function test_a_bad_rate_is_refused_and_not_written(string $key, string $value): void
    {
        DB::table('configs')->updateOrInsert(['name' => $key], ['value' => '5']);

        $this->assertSame(422, $this->send('/admin/level-exp-rates', [$key => $value])->getStatusCode(), $key);
        $this->assertSame('5', $this->config($key));
    }

    public static function badRates(): array
    {
        return [
            'negative' => ['exp_charge_percentage', '-0.5'],
            'text' => ['exp_charge_percentage', 'abc'],
            'absurd' => ['exp_charge_percentage', '1000000'],
            'empty' => ['exp_charge_percentage', ''],
        ];
    }

    public function test_the_tab_posts_exactly_the_keys_the_controller_owns(): void
    {
        $view = file_get_contents(base_path('Modules/Levels/Resources/views/admin/settings/work.blade.php'));
        preg_match_all("~'key'\\s*=>\\s*'([a-z_]+)'~", $view, $m);

        $this->assertEqualsCanonicalizing(LevelSettingsController::EXP_KEYS, $m[1]);
    }
    public function test_the_tab_asks_for_the_preview_only_while_it_is_the_open_tab(): void
    {
        $view = file_get_contents(base_path('Modules/Levels/Resources/views/admin/settings/work.blade.php'));
        $schedule = strpos($view, 'function scheduleUpdate()');
        $this->assertNotFalse($schedule);
        $this->assertStringContainsString('if (!tabIsOpen()) return;', substr($view, $schedule, 200), 'scheduleUpdate fires the request even when the tab is hidden');
        $this->assertStringContainsString('MutationObserver', $view);
    }

    public function test_the_preview_answers_json_never_500(): void
    {
        $form = ['level_type' => 2, 'levels_count' => 100, 'first_exp' => 500, 'last_exp' => 50000000];
        $ok = $this->send('/admin/level-curve-preview', $form);
        $this->assertSame(200, $ok->getStatusCode());
        $this->assertTrue($ok->json('status'));
        $this->assertArrayHasKey('will_reject', $ok->json('tail'));

        foreach ([[], ['level_type' => 'x'] + $form, ['last_exp' => 10, 'levels_count' => 500] + $form, ['last_exp' => ''] + $form, ['last_exp' => 999999999999999999] + $form] as $bad) {
            $this->assertLessThan(500, $this->send('/admin/level-curve-preview', $bad)->getStatusCode(), json_encode($bad));
        }
    }

    public function test_the_preview_accepts_the_largest_last_level_and_refuses_one_more(): void
    {
        $max = \Modules\Levels\Services\LevelCurveService::MAX_LAST_EXP;
        $form = ['level_type' => 2, 'levels_count' => 5, 'first_exp' => 500];

        $ok = $this->send('/admin/level-curve-preview', $form + ['last_exp' => $max]);
        $this->assertSame(200, $ok->getStatusCode());
        $this->assertSame($max, $ok->json('curve.5'), 'the last level is the asked one exactly');

        $this->assertSame(422, $this->send('/admin/level-curve-preview', $form + ['last_exp' => $max + 1])->getStatusCode());
        $this->assertSame(422, $this->send('/admin/level-curve-preview', $form + ['last_exp' => 0])->getStatusCode());
    }

    public function test_with_the_feature_closed_the_preview_is_refused_not_a_server_error(): void
    {
        DB::table('app_features')->updateOrInsert(['slug' => 'levels'], ['name' => 'levels', 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);
        Cache::forget('app_feature_status_levels');

        $status = $this->send('/admin/level-curve-preview', ['level_type' => 2, 'levels_count' => 10, 'first_exp' => 500, 'last_exp' => 100000])->getStatusCode();
        Cache::forget('app_feature_status_levels');

        $this->assertContains($status, [403, 404]);
    }

    public function test_the_settings_page_and_the_menu_carry_no_cp_level(): void
    {
        $this->app['auth']->forgetGuards();
        $html = $this->actingAs($this->admin(), 'admin')->get('/admin/level-settings')->assertOk()->getContent();

        foreach (['exp_cp_percentage', 'CP level', 'مستوى الـ CP', 'vips-cp'] as $word) {
            $this->assertStringNotContainsString($word, $html, "the page still shows {$word}");
        }
        $slots = json_decode((string) file_get_contents(base_path('Modules/Levels/feature.json')), true)['slots'];
        $this->assertNotContains('vips-cp', array_column($slots['panel_menu'][0]['children'], 'uri'));
        $this->assertFalse(method_exists(\Modules\Levels\Admin\Controllers\VipController::class, 'cpIndex'));
        $this->assertSame(['exp_charge_percentage'], LevelSettingsController::EXP_KEYS);
    }

    public function test_every_xp_source_is_a_card_with_its_name_ladder_switch_and_three_labelled_values(): void
    {
        \Modules\Levels\Support\ExpSourceCatalog::register('qa.shot', 'levels', 'qa shot', 'charm');
        $this->app['auth']->forgetGuards();
        $html = $this->actingAs($this->admin(), 'admin')->get('/admin/level-settings')->assertOk()->getContent();
        \App\Admin\Support\PanelSlots::forget(\Modules\Levels\Support\ExpSourceCatalog::PLACE, 'qa.shot');

        $this->assertStringNotContainsString('id="xp_levels_admin_wealth_on"', $html, 'the manual grants are not a rate');
        $this->assertStringContainsString(__('Attraction level'), $html, 'the sources are grouped by the level they feed');
        $this->assertStringNotContainsString('data-label="' . __('Daily limit per user') . '"', $html, 'the sources are not a table whose headers fall into a row');
        foreach (['qa_shot'] as $source) {
            foreach (['_on', '_m', '_f', '_d'] as $part) {
                $this->assertStringContainsString('id="xp_' . $source . $part . '"', $html, "{$source}{$part}");
            }
            foreach (['m', 'f', 'd'] as $part) {
                $this->assertMatchesRegularExpression('#<label[^>]*for="xp_' . $source . '_' . $part . '"[^>]*>[^<]+#', $html, 'each value has its label');
            }
        }
    }

    public function test_the_apply_button_is_the_save_bar_of_the_generator_card_and_the_xp_banner_is_three_short_points(): void
    {
        $this->app['auth']->forgetGuards();
        $html = $this->actingAs($this->admin(), 'admin')->get('/admin/level-settings')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<div[^>]*pnl-savebar[^>]*id="curveApplyBar"[^>]*>.*?<button type="submit" class="pnl-btn pnl-btn--primary">.*?' . preg_quote(__('Apply to levels'), '#') . '#s', $html);
        $this->assertStringNotContainsString('id="curveApplyBtn"', $html, 'no loose button under the card');

        $banner = substr($html, strpos($html, __('How the points are counted')), 2500);
        $this->assertSame(3, substr_count(substr($banner, 0, strpos($banner, '</ul>')), '<li>'));
        foreach (['Multiplier: ', 'Fixed points: ', 'Daily limit: '] as $lead) {
            $this->assertStringContainsString($lead, $banner);
        }
    }

    public function test_the_curve_generator_asks_for_the_last_level_and_its_preview_fits_a_phone(): void
    {
        $view = file_get_contents(base_path('Modules/Levels/Resources/views/admin/settings/work.blade.php'));

        $this->assertStringNotContainsString('growth_pct', $view, 'the growth rate that compounds into billions is gone');
        $this->assertStringContainsString('name="last_exp"', $view);
        $this->assertStringContainsString('mobile="scroll"', $view, 'the preview is one compact row per level, not a stack of cards');
        $this->assertStringContainsString('HEAD_ROWS = 10, TAIL_ROWS = 5', $view);
        $this->assertStringNotContainsString("statsRow.style.display = 'flex'", $view, 'a flex row squeezed the figure cards into broken lines on a phone');
        $this->assertDoesNotMatchRegularExpression('/\sstyle="/', $view, 'the look belongs to the kit');
    }
}
