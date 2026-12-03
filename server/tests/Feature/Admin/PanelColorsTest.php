<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Support\PanelColors;
use App\Support\PanelPalette;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Owner decision 2026-11-03: the panel owns six colours (primary, secondary, background, card, text, header); every other colour of the
 * app, and the whole dark look, is computed from them. GET colors serves all 58 roles in both looks, always valid, in the same shape.
 */
class PanelColorsTest extends TestCase
{
    use DatabaseTransactions, ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        Cache::flush();
    }

    private function admin(string $role): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-colors-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId($role), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    private function palette(): array
    {
        return $this->getJson('/api/colors/v2')->assertOk()->json('data.palette');
    }

    private function stored(string $role): ?string
    {
        $v = DB::table('settings')->where('key', PanelColors::key($role))->value('value');

        return $v === null ? null : (string) $v;
    }

    private function migration(): object
    {
        return require database_path('migrations/2026_11_11_000000_reduce_panel_colors_to_six.php');
    }

    public function test_the_panel_owns_six_colours_and_the_api_serves_all_fifty_eight_computed_from_them(): void
    {
        $this->assertSame(['primary', 'secondary', 'background', 'card', 'text', 'header'], PanelColors::roles());
        DB::table('settings')->where('key', 'like', 'palette\\_%')->delete();

        $palette = $this->palette();

        foreach (['light', 'dark'] as $mode) {
            $this->assertSame(PanelPalette::ROLES, array_keys($palette[$mode]));
            $this->assertCount(58, $palette[$mode]);
        }
        $this->assertSame(PanelPalette::compute(PanelColors::defaults()), ['light' => $palette['light'], 'dark' => $palette['dark']]);
        $this->assertSame('#047857', $palette['light']['primary']);
        $this->assertSame('#F6F8FC', $palette['light']['background']);
    }

    public function test_the_migration_moves_the_colour_version_forward_so_the_apps_refetch(): void
    {
        $old = (string) (time() + 500);
        foreach (['colors_updated_at', 'color_setting_updated_at'] as $key) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $old, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('settings')->updateOrInsert(['key' => 'palette_light_primary'], ['value' => '#123456', 'created_at' => now(), 'updated_at' => now()]);

        $this->migration()->up();

        foreach (['colors_updated_at', 'color_setting_updated_at'] as $key) {
            $this->assertGreaterThan((int) $old, (int) DB::table('settings')->where('key', $key)->value('value'), $key);
        }
    }

    public function test_the_admin_changes_a_colour_and_the_api_serves_it_at_once_in_both_looks(): void
    {
        $admin = $this->admin('administrator');
        $before = $this->palette();
        $this->assertNotSame('#B0267F', $before['light']['primary']);

        $this->actingAs($admin, 'admin')->post('/admin/app-colors/update', ['colors' => ['primary' => '#b0267f']])->assertRedirect();

        $this->assertSame('#B0267F', $this->stored('primary'));
        $after = $this->palette();
        $this->assertSame('#B0267F', $after['light']['primary'], 'the answer was cached; the save has to move the version');
        $this->assertNotSame($before['dark']['primary'], $after['dark']['primary'], 'the dark look follows the brand colour');
        $this->assertSame($before['light']['background'], $after['light']['background']);
        $this->assertNotSame($before['version'], $after['version']);

        $again = $this->getJson('/api/colors')->assertOk()->json('data');
        $this->assertSame('#B0267F', $again['primary_color'], 'the old key follows the light look');
    }

    public function test_a_wrong_colour_is_refused_with_422_and_nothing_at_all_is_stored(): void
    {
        $admin = $this->admin('administrator');
        $before = $this->palette();

        $bads = ['red', '#12345', '#GGGGGG', '', '#1234567', '#80112233', 'javascript:alert(1)', ['x']];
        foreach ($bads as $bad) {
            $this->actingAs($admin, 'admin')->postJson('/admin/app-colors/update', ['colors' => ['text' => '#111111', 'primary' => $bad]])->assertStatus(422);
        }
        $this->actingAs($admin, 'admin')->postJson('/admin/app-colors/update', ['colors' => ['no_such_color' => '#111111']])->assertStatus(422);
        $this->actingAs($admin, 'admin')->postJson('/admin/app-colors/update', ['colors' => ['scrim' => '#111111']])->assertStatus(422);

        $this->assertSame($before['light'], $this->palette()['light'], 'the valid colour sent beside the bad one was not stored either');
    }

    public function test_the_forms_the_panel_field_accepts_are_accepted_and_stored_as_full_hex(): void
    {
        $admin = $this->admin('administrator');

        $this->actingAs($admin, 'admin')->postJson('/admin/app-colors/update', ['colors' => ['primary' => '#f0a', 'text' => 'abc', 'card' => 'a1b2c3']])->assertRedirect();

        $this->assertSame('#FF00AA', $this->stored('primary'));
        $this->assertSame('#AABBCC', $this->stored('text'));
        $this->assertSame('#A1B2C3', $this->stored('card'));
        $this->actingAs($admin, 'admin')->postJson('/admin/app-colors/update', ['colors' => ['primary' => 'ff']])->assertStatus(422);
    }

    public function test_a_hard_colour_is_moved_until_it_reads_not_refused(): void
    {
        $admin = $this->admin('administrator');

        $this->actingAs($admin, 'admin')->post('/admin/app-colors/update', ['colors' => ['text' => '#F6F8FC', 'background' => '#F6F8FC', 'card' => '#F6F8FC']])->assertRedirect();

        $this->assertSame('#F6F8FC', $this->stored('text'), 'what the admin typed is what is stored');
        $light = $this->palette()['light'];
        $this->assertGreaterThanOrEqual(4.5, PanelPalette::contrast(PanelPalette::rgb(substr($light['text'], 1)), PanelPalette::rgb(substr($light['background'], 1))));
        $this->assertNotSame('#F6F8FC', $light['text']);
    }

    public function test_a_bad_row_written_by_another_saver_never_reaches_the_app(): void
    {
        DB::table('settings')->where('key', PanelColors::key('card'))->update(['value' => '']);
        DB::table('settings')->where('key', PanelColors::key('text'))->update(['value' => 'javascript:alert(1)']);
        Cache::flush();

        $data = $this->getJson('/api/colors/v2')->assertOk()->json('data');

        $this->assertSame('#FFFFFF', $data['palette']['light']['card']);
        $this->assertSame('#0B1020', $data['palette']['light']['text']);
        $this->assertSame('#FFFFFF', $data['card_color']);
        foreach (array_merge($data['palette']['light'], $data['palette']['dark']) as $role => $hex) {
            $this->assertMatchesRegularExpression('/^#([0-9A-F]{6}|[0-9A-F]{8})$/D', $hex, $role);
        }
    }

    public function test_the_old_keys_keep_their_names_and_shape(): void
    {
        $data = $this->getJson('/api/colors/v2')->assertOk()->json('data');

        foreach (['primary_color', 'secondary_color', 'text_header_color', 'button_text_color', 'text_primary_color', 'text_secondary_color', 'icon_color', 'card_color'] as $key) {
            $this->assertMatchesRegularExpression('/^#[0-9A-F]{6}$/D', $data[$key], $key);
        }
        foreach (['bottom_color', 'active_color', 'inactive_color'] as $key) {
            $this->assertMatchesRegularExpression('/^#[0-9A-F]{6}$/D', $data['bottom_nav'][$key], $key);
        }
        foreach (['app_primary_color_grad', 'text_header_color_grad', 'card_color_grad'] as $key) {
            $this->assertSame('solid', $data[$key]['type']);
        }
        $this->assertSame(['version', 'light', 'dark'], array_keys($data['palette']));
        $this->assertArrayHasKey('nav_icons', $data);
        $this->assertArrayHasKey('regions', $data);
    }

    public function test_the_body_colour_field_is_gone_and_the_page_colour_is_the_light_look_s_background(): void
    {
        $data = $this->getJson('/api/colors/v2')->assertOk()->json('data');

        $this->assertArrayNotHasKey('body_color', $data, 'no build reads it: the page colours are the palette');
        $this->assertSame($data['palette']['light']['background'], $data['regions']['body']['colors'][0]);
        $this->assertSame($data['palette']['light']['background'], $data['background']['value']);
        $this->assertNotSame($data['palette']['dark']['background'], $data['regions']['body']['colors'][0], 'the page of the light look is not the dark one');
    }

    /**
     * Over HTTP the panel's RBAC layer answers "Permission denied" with an exit() (it ends phpunit itself), so the controller's own
     * check is called directly: it is the second lock, for a route that ever reaches it.
     */
    public function test_a_panel_user_without_the_settings_permission_gets_403(): void
    {
        $nobody = $this->admin('qa-colors-nobody');
        $before = $this->palette();
        \Encore\Admin\Facades\Admin::guard()->login($nobody);
        $controller = new \App\Http\Controllers\PanelColorsController();

        foreach ([
            fn () => $controller->update(\Illuminate\Http\Request::create('/admin/app-colors/update', 'POST', ['colors' => ['primary' => '#ABCDEF']])),
            fn () => $controller->reset(\Illuminate\Http\Request::create('/admin/app-colors/reset', 'POST')),
        ] as $call) {
            try {
                $call();
                $this->fail('the call was not refused');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }

        $this->assertSame($before, $this->palette());
    }

    public function test_back_to_default_restores_the_six(): void
    {
        $admin = $this->admin('administrator');
        $this->actingAs($admin, 'admin')->post('/admin/app-colors/update', ['colors' => ['primary' => '#ABCDEF', 'header' => '#FEDCBA']])->assertRedirect();

        $this->actingAs($admin, 'admin')->post('/admin/app-colors/reset')->assertRedirect();

        $this->assertSame(PanelColors::defaults(), PanelColors::six());
    }

    public function test_the_page_has_six_fields_for_the_light_look_and_none_for_the_dark_in_both_languages(): void
    {
        $admin = $this->admin('administrator');
        $note = 'The dashboard changes at once. To see the new colors in the app, open the app and close it twice: the first time it fetches and saves them, the next time it applies them.';
        foreach (['en', 'ar'] as $locale) {
            app()->setLocale($locale);
            $html = $this->actingAs($admin, 'admin')->get('/admin/settings?tab=appColorsSettings')->assertOk()->getContent();
            foreach (PanelColors::roles() as $role) {
                $this->assertStringContainsString('name="colors[' . $role . ']"', $html, "$locale $role");
            }
            $this->assertSame(6, preg_match_all('/name="colors\[/', $html), "$locale: six fields only");
            $this->assertStringNotContainsString('colors[dark]', $html);
            $this->assertStringNotContainsString('colors[light]', $html);
            $this->assertStringNotContainsString('Advanced', $html);
            $this->assertStringContainsString(e(__($note)), $html);
            $this->assertStringContainsString(e(__('Back to default')), $html);
        }
        $this->assertNotSame(__($note, [], 'en'), __($note, [], 'ar'));
        foreach (PanelColors::describe() as $meta) {
            foreach (['label', 'hint'] as $part) {
                $this->assertNotSame($meta[$part], __($meta[$part], [], 'ar'), 'Arabic ' . $part . ': ' . $meta[$part]);
            }
        }
    }

    public function test_the_migration_keeps_the_six_the_admin_set_and_removes_every_old_row(): void
    {
        DB::table('settings')->where('key', 'like', 'palette\\_%')->delete();
        foreach (['light', 'dark'] as $mode) {
            foreach (PanelPalette::ROLES as $role) {
                DB::table('settings')->insert(['key' => "palette_{$mode}_{$role}", 'value' => '#123456', 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        DB::table('settings')->where('key', 'palette_light_primary')->update(['value' => '#abc']);
        DB::table('settings')->where('key', 'palette_light_text')->update(['value' => 'javascript:alert(1)']);

        $this->migration()->up();

        $this->assertSame(0, DB::table('settings')->where('key', 'like', 'palette\\_light\\_%')->orWhere('key', 'like', 'palette\\_dark\\_%')->count());
        $rows = DB::table('settings')->where('key', 'like', 'palette\\_%')->pluck('value', 'key')->all();
        ksort($rows);
        $this->assertSame([
            'palette_background' => '#123456', 'palette_card' => '#123456', 'palette_header' => '#123456', 'palette_primary' => '#AABBCC',
            'palette_secondary' => '#123456', 'palette_text' => '#0B1020',
        ], $rows, 'the admin\'s colours are kept, a broken one starts from the default');

        $this->migration()->up();
        $this->assertSame($rows, tap(DB::table('settings')->where('key', 'like', 'palette\\_%')->pluck('value', 'key')->all(), 'ksort'), 'a second run changes nothing');
    }

    public function test_the_migration_on_an_empty_database_writes_the_six_defaults(): void
    {
        DB::table('settings')->where('key', 'like', 'palette\\_%')->delete();

        $this->migration()->up();

        $rows = DB::table('settings')->where('key', 'like', 'palette\\_%')->pluck('value', 'key')->all();
        $this->assertCount(6, $rows);
        foreach (PanelColors::defaults() as $role => $hex) {
            $this->assertSame($hex, $rows['palette_' . $role]);
        }
    }

    public function test_the_code_holds_no_colour_default(): void
    {
        $controller = (string) file_get_contents(app_path('Http/Controllers/Api/V1/ColorController.php'));
        $this->assertStringNotContainsString('COLOR_DEFAULTS', $controller);
        $this->assertDoesNotMatchRegularExpression('/#[0-9A-Fa-f]{6}\b/', $controller);
        $this->assertDoesNotMatchRegularExpression('/#[0-9A-Fa-f]{6}\b/', (string) file_get_contents(app_path('Support/PanelColors.php')));
    }

    // ── a named theme owns the colours (owner decision 11-24): the page says so, saving and back-to-default are refused ──

    private function themeSays(mixed $answer): void
    {
        $calls = new \ReflectionProperty(\App\Support\FeatureCalls::class, 'calls');
        $all = $calls->getValue();
        unset($all['themes.fixed_colors_active']);
        $calls->setValue(null, $all);
        if ($answer !== 'not installed') {
            \App\Support\FeatureCalls::register('themes.fixed_colors_active', 'zz_probe_themes', fn () => $answer);
        }
        $this->beforeApplicationDestroyed(function () use ($calls) {
            $all = $calls->getValue();
            unset($all['themes.fixed_colors_active']);
            $calls->setValue(null, $all);
        });
    }

    public function test_while_a_named_theme_is_active_saving_is_refused_nothing_is_stored_and_the_page_says_why(): void
    {
        $admin = $this->admin('administrator');
        $before = PanelColors::six();
        $storedBefore = $this->stored('primary');
        $this->themeSays(true);

        $this->actingAs($admin, 'admin')->postJson('/admin/app-colors/update', ['colors' => ['primary' => '#ABCDEF']])->assertStatus(422);

        $this->assertSame($before, PanelColors::six());
        $this->assertSame($storedBefore, $this->stored('primary'));
        foreach (['en', 'ar'] as $locale) {
            app()->setLocale($locale);
            $html = $this->actingAs($admin, 'admin')->get('/admin/settings?tab=appColorsSettings')->assertOk()->getContent();
            $this->assertStringContainsString('data-colors-locked', $html);
            $this->assertStringContainsString(e(__('Colours are not available on this theme. To change the colours, switch to the default theme first')), $html);
            $this->assertMatchesRegularExpression('/<fieldset[^>]* disabled[ >]/', $html, "$locale: the fields are off");
            $this->assertStringNotContainsString('id="colorsReset"', $html, "$locale: no back-to-default form");
        }
        $this->assertNotSame(__('Colours are not available on this theme. To change the colours, switch to the default theme first', [], 'en'), __('Colours are not available on this theme. To change the colours, switch to the default theme first', [], 'ar'));
    }

    public function test_while_a_named_theme_is_active_back_to_default_is_refused_too(): void
    {
        $admin = $this->admin('administrator');
        $this->actingAs($admin, 'admin')->post('/admin/app-colors/update', ['colors' => ['primary' => '#ABCDEF']])->assertRedirect();
        $saved = PanelColors::six();
        $this->assertSame('#ABCDEF', strtoupper($saved['primary']));
        $this->themeSays(true);

        $this->actingAs($admin, 'admin')->postJson('/admin/app-colors/reset')->assertStatus(422);

        $this->assertSame($saved, PanelColors::six(), 'the colours the admin had are still there');
    }

    public function test_when_the_theme_is_the_default_one_the_page_and_the_saving_work_as_always(): void
    {
        $admin = $this->admin('administrator');
        $this->themeSays(false);

        $this->actingAs($admin, 'admin')->post('/admin/app-colors/update', ['colors' => ['primary' => '#ABCDEF']])->assertRedirect();
        $this->assertSame('#ABCDEF', strtoupper(PanelColors::six()['primary']));
        $html = $this->actingAs($admin, 'admin')->get('/admin/settings?tab=appColorsSettings')->assertOk()->getContent();
        $this->assertStringNotContainsString('data-colors-locked', $html);
        $this->assertDoesNotMatchRegularExpression('/<fieldset[^>]* disabled[ >]/', $html);
        $this->assertStringContainsString('id="colorsReset"', $html);
        $this->actingAs($admin, 'admin')->post('/admin/app-colors/reset')->assertRedirect();
        $this->assertSame(PanelColors::defaults(), PanelColors::six());
    }

    public static function noAnswer(): array
    {
        return ['the feature is not installed (no call)' => ['not installed'], 'the call says nothing (null)' => [null], 'a truthy thing that is not true' => ['yes'], 'zero' => [0]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('noAnswer')]
    public function test_with_no_real_true_from_the_theme_the_page_stays_as_it_was(mixed $answer): void
    {
        $admin = $this->admin('administrator');
        $this->themeSays($answer);

        $this->actingAs($admin, 'admin')->post('/admin/app-colors/update', ['colors' => ['primary' => '#ABCDEF']])->assertRedirect();
        $html = $this->actingAs($admin, 'admin')->get('/admin/settings?tab=appColorsSettings')->assertOk()->getContent();

        $this->assertSame('#ABCDEF', strtoupper(PanelColors::six()['primary']));
        $this->assertStringNotContainsString('data-colors-locked', $html);
    }

    public function test_the_themes_own_line_is_shown_when_it_has_one(): void
    {
        \Illuminate\Support\Facades\Lang::addLines(['colors.locked' => 'THE THEME SAYS NO'], app()->getLocale(), 'themes');
        $this->themeSays(true);

        $html = $this->actingAs($this->admin('administrator'), 'admin')->get('/admin/settings?tab=appColorsSettings')->assertOk()->getContent();

        $this->assertStringContainsString('THE THEME SAYS NO', $html);
    }

    // ── the colours are written by their own page only (a generic settings saver strips them) ──

    public static function genericSavers(): array
    {
        return ['app config' => ['/admin/app-config/update'], 'app settings' => ['/admin/app-settings/update']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('genericSavers')]
    public function test_while_a_named_theme_is_active_a_generic_settings_post_does_not_change_the_colours(string $url): void
    {
        $admin = $this->admin('administrator');
        $before = PanelColors::six();
        $storedBefore = $this->stored('primary');
        $this->themeSays(true);

        $this->actingAs($admin, 'admin')->post($url, ['palette_primary' => '#123456', 'palette_header' => '#654321'])->assertRedirect();

        $this->assertSame($before, PanelColors::six());
        $this->assertSame($storedBefore, $this->stored('primary'));
        $this->assertNotSame('#123456', strtolower((string) $this->stored('primary')));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('genericSavers')]
    public function test_a_raw_value_that_is_not_a_colour_is_never_stored_by_a_generic_settings_post(string $url): void
    {
        $admin = $this->admin('administrator');
        $before = PanelColors::six();
        $storedBefore = $this->stored('card');

        $this->actingAs($admin, 'admin')->post($url, ['palette_card' => 'javascript:alert(1)', 'PALETTE_text' => '<script>x</script>'])->assertRedirect();

        $this->assertSame($storedBefore, $this->stored('card'));
        $this->assertSame($before, PanelColors::six());
        $this->assertNull(DB::table('settings')->where('value', 'like', '%javascript:%')->first());
        $this->assertNull(DB::table('settings')->where('value', 'like', '%<script>%')->first());
    }

    public function test_the_colours_page_still_saves_a_valid_colour_and_judges_a_bad_one(): void
    {
        $admin = $this->admin('administrator');

        $this->actingAs($admin, 'admin')->post('/admin/app-colors/update', ['colors' => ['card' => '#ABCDEF']])->assertRedirect();
        $this->assertSame('#ABCDEF', strtoupper(PanelColors::six()['card']));
        $this->actingAs($admin, 'admin')->postJson('/admin/app-colors/update', ['colors' => ['card' => 'javascript:alert(1)']])->assertStatus(422);
        $this->assertSame('#ABCDEF', strtoupper(PanelColors::six()['card']));
    }

    public function test_a_colour_key_is_known_in_any_letter_case_and_the_filter_strips_it(): void
    {
        foreach (['palette_primary', 'PALETTE_PRIMARY', 'Palette_Primary', 'PALETTE_text'] as $key) {
            $this->assertTrue(PanelColors::isColorKey($key), $key);
        }
        foreach (['palette_nothing', 'palette_', 'brand_primary', 'primary'] as $key) {
            $this->assertFalse(PanelColors::isColorKey($key), $key);
        }

        $left = \App\Services\SettingsService::withoutProtectedSettingKeys(['PALETTE_PRIMARY' => '#123456', 'Palette_Card' => 'x', 'support_phone' => '1'], $stripped);

        $this->assertSame(['support_phone' => '1'], $left);
        $this->assertEqualsCanonicalizing(['PALETTE_PRIMARY', 'Palette_Card'], $stripped);
    }
}
