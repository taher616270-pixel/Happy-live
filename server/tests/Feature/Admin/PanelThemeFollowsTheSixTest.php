<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Support\PanelColors;
use App\Support\PanelPalette;
use App\Support\PanelTheme;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Owner decision 2026-11-03: the panel takes the app's colours; one place (Settings > App colors) changes both. The panel's token file and its
 * e-mail theme are written from the six colours; the Dashboard Appearance page and its twelve settings are gone.
 */
class PanelThemeFollowsTheSixTest extends TestCase
{
    use DatabaseTransactions;

    private const SIX = ['primary' => '#047857', 'secondary' => '#7C3AED', 'background' => '#F4F1EA', 'card' => '#FFFFFF', 'text' => '#10201A', 'header' => '#E8F3EE'];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function store(array $six): void
    {
        foreach ($six as $role => $hex) {
            DB::table('settings')->updateOrInsert(['key' => PanelColors::key($role)], ['value' => $hex]);
        }
    }

    /** the declarations of one block of the token file: name => value */
    private function block(string $css, string $selector): array
    {
        $start = strpos($css, $selector . ' {');
        $this->assertNotFalse($start, $selector);
        $body = substr($css, $start, strpos($css, "\n    }", $start) - $start);
        preg_match_all('/(--[a-z0-9-]+):\s*([^;]+);/', $body, $m);

        return array_combine($m[1], array_map('trim', $m[2]));
    }

    public function test_the_token_file_is_the_palette_of_the_six_in_both_looks_and_follows_a_new_value(): void
    {
        foreach ([self::SIX, array_merge(self::SIX, ['primary' => '#B91C1C', 'background' => '#101820'])] as $six) {
            $this->store($six);
            $palette = PanelPalette::compute(PanelColors::six());
            $css = view('css.theme-token-values')->render();

            $light = $this->block($css, ':root, .light-mode');
            $dark = $this->block($css, 'html.dark-mode, .dark-mode');

            $this->assertSame($palette['light']['primary'], $light['--accent']);
            $this->assertSame($palette['light']['background'], $light['--app-bg']);
            $this->assertSame($palette['light']['card'], $light['--surface']);
            $this->assertSame($palette['light']['text'], $light['--text-primary']);
            $this->assertSame($palette['light']['danger'], $light['--danger']);
            $this->assertSame($palette['dark']['primary'], $dark['--accent']);
            $this->assertSame($palette['dark']['background'], $dark['--app-bg']);
            $this->assertSame($palette['dark']['card'], $dark['--surface']);
            $this->assertNotSame($light['--app-bg'], $dark['--app-bg']);
        }
    }

    public function test_the_token_file_writes_every_colour_as_a_palette_value_and_types_none(): void
    {
        $css = view('css.theme-token-values')->render();
        $source = (string) file_get_contents(resource_path('views/css/theme-token-values.blade.php'));

        $this->assertSame(0, preg_match_all('/#[0-9a-fA-F]{3,8}\b/', $source), 'the file source holds no colour');
        $this->assertSame(0, preg_match_all('/\brgba?\(|\bhsla?\(/', $source), 'nor an rgb()/hsl() colour');
        $values = PanelTheme::tokens();
        foreach (['light', 'dark'] as $look) {
            foreach ($values[$look] as $name => $value) {
                // a palette colour, or "transparent" for the one token that can be "no outline" (--accent-outline: the fill is its own outline), or what is not a
                // colour: the share of a colour (--accent-pill-share: how much of --accent-pill-tone the pill of the active item is) and the browser's scheme
                $shape = ['--accent-pill-share' => '/^\d{1,2}%$/', '--scheme' => '/^(light|dark)$/'][$name] ?? '/^(#[0-9A-F]{6}([0-9A-F]{2})?|transparent)$/';
                $this->assertMatchesRegularExpression($shape, $value, "$look $name");
                $this->assertStringContainsString($name . ': ' . $value . ';', $css, "$look $name is in the file");
            }
        }
    }

    public function test_the_text_the_panel_prints_on_a_button_fill_reaches_four_and_a_half_for_any_six(): void
    {
        foreach ([self::SIX, array_merge(self::SIX, ['primary' => '#FFD400']), array_merge(self::SIX, ['primary' => '#101010', 'card' => '#101010'])] as $six) {
            foreach (PanelTheme::tokens($six) as $look => $t) {
                foreach (['accent' => 'on-btn-accent', 'btn-danger-bg' => 'on-btn-danger', 'btn-warning-bg' => 'on-btn-warning', 'btn-success-bg' => 'on-btn-success'] as $fill => $on) {
                    $bg = $t['--' . $fill] ?? null;
                    $this->assertNotNull($bg, "$look $fill");
                    $this->assertGreaterThanOrEqual(4.5, PanelPalette::contrast(PanelPalette::rgb($bg), PanelPalette::rgb($t['--' . $on])), "$look $fill/$on");
                }
                $this->assertGreaterThanOrEqual(4.5, PanelPalette::contrast(PanelPalette::rgb($t['--text-secondary']), PanelPalette::rgb($t['--surface-sunken'])), "$look secondary text on sunken");
            }
        }
    }

    public function test_the_danger_button_reads_five_to_one_in_both_looks_for_any_six(): void
    {
        foreach ([self::SIX, array_merge(self::SIX, ['primary' => '#FFD400']), array_merge(self::SIX, ['primary' => '#101010', 'card' => '#101010'])] as $six) {
            foreach (PanelTheme::tokens($six) as $look => $t) {
                $this->assertGreaterThanOrEqual(5.0, PanelPalette::contrast(PanelPalette::rgb($t['--btn-danger-bg']), PanelPalette::rgb($t['--on-btn-danger'])), "$look danger button");
            }
        }
    }

    public function test_the_mail_theme_is_painted_from_the_six_and_follows_a_new_value(): void
    {
        $this->store(self::SIX);
        $html = strtolower((string) app(\Illuminate\Mail\Markdown::class)->render('mail::message', ['slot' => 'Hello']));
        $m = PanelTheme::mail();

        $this->assertSame(self::SIX['primary'], $m['primary']);
        $this->assertStringContainsString(strtolower($m['body']), $html, 'the page colour paints the wrapper');
        $this->assertStringContainsString(strtolower($m['text']), $html, 'the text colour paints the headings');
        $this->assertSame(0, preg_match_all('/#[0-9a-fA-F]{3,6}\b/', (string) file_get_contents(resource_path('views/vendor/mail/html/themes/default.blade.php'))), 'no colour typed in the mail theme');
        $this->assertGreaterThanOrEqual(4.5, PanelPalette::contrast(PanelPalette::rgb($m['link']), PanelPalette::rgb($m['card'])));
        $this->assertGreaterThanOrEqual(4.5, PanelPalette::contrast(PanelPalette::rgb($m['on_success']), PanelPalette::rgb($m['success'])));
        $this->assertGreaterThanOrEqual(4.5, PanelPalette::contrast(PanelPalette::rgb($m['on_danger']), PanelPalette::rgb($m['danger'])));

        $this->store(['background' => '#102030']);
        $this->assertStringContainsString('#102030', strtolower((string) app(\Illuminate\Mail\Markdown::class)->render('mail::message', ['slot' => 'Hello'])));
    }

    public function test_the_dashboard_appearance_page_and_its_settings_are_gone(): void
    {
        $this->assertFalse(Route::has('admin.panel-appearance'));
        $this->assertFalse(Route::has('admin.panel-appearance.save'));
        $this->assertFileDoesNotExist(app_path('Admin/Controllers/PanelAppearanceController.php'));

        $keys = ['panel_accent', 'panel_accent_strong', 'panel_sidebar_bg', 'panel_sidebar_text', 'panel_app_bg', 'panel_surface', 'panel_text', 'panel_text_muted', 'panel_border', 'panel_success', 'panel_danger', 'panel_warning'];
        foreach ($keys as $key) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => '#123456']);
        }
        DB::table('settings')->updateOrInsert(['key' => 'panel_text_color'], ['value' => '#ffffff']);

        (require database_path('migrations/2026_11_11_000200_remove_the_dashboard_appearance_settings.php'))->up();

        $this->assertSame(0, DB::table('settings')->whereIn('key', $keys)->count());
        $this->assertSame(1, DB::table('settings')->where('key', 'panel_text_color')->count(), 'a neighbouring key is not ours');
    }
}
