<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Support\PanelColors;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The panel's stylesheets print on a flat fill the text that reads on that fill (the token of its tone), and the look-dependent tokens are worked out
 * where a look is worn. What the tokens are for any six is PanelTokensReadForAnySixTest; this keeps the rules from going back to a text that is only
 * right on one of the fills: --on-color is the near-white of the app's dark surfaces (an avatar, a scrim), and on the brand colour, a tone or a grey
 * text colour it is 1:1 to 3:1 in the dark look and on a pale brand colour.
 */
class PanelStylesheetsReadTheTextOfEachFillTest extends TestCase
{
    use DatabaseTransactions;

    /** the stylesheets of the panel's pages (the panel engine, the shell, the widgets, the kit, the skin) and the theme layer */
    private const SHEETS = ['public/css/panel-engine.css', 'public/css/panel-widgets.css', 'public/css/panel-shell.css', 'public/css/engine-skin.css', 'public/css/panel-kit.css', 'resources/views/css/theme-tokens.blade.php', 'resources/views/css/theme-token-values.blade.php'];

    /** the fills whose text is not the near-white constant: the brand colour, the four tones, the grey and the ink of a badge */
    private const FILLS = 'accent|success|info|warning|danger|text-secondary|text-primary';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function sheet(string $path): string
    {
        $css = (string) file_get_contents(dirname(__DIR__, 3) . '/' . $path);

        return (string) preg_replace('#/\*.*?\*/#s', '', $css);
    }

    /** @return list<array{0: string, 1: string}> selector and body of every flat rule of a stylesheet (a rule inside @media is one too) */
    private function rules(string $css): array
    {
        preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $m, PREG_SET_ORDER);

        return array_map(fn (array $r): array => [trim($r[1]), $r[2]], $m);
    }

    public function test_no_rule_prints_the_near_white_constant_on_the_brand_colour_a_tone_or_a_grey(): void
    {
        $bad = [];
        foreach (self::SHEETS as $path) {
            foreach ($this->rules($this->sheet($path)) as [$selector, $body]) {
                $near = (bool) preg_match('/(?<![\w-])color\s*:\s*var\(--on-color\)/', $body);
                $fill = (bool) preg_match('/(?<![\w-])background(?:-color)?\s*:[^;]*var\(--(?:' . self::FILLS . ')\)/', $body);
                if ($near && $fill) {
                    $bad[] = "$path: " . preg_replace('/\s+/', ' ', $selector);
                }
            }
        }

        $this->assertSame([], $bad, 'use --on-accent, --on-success, --on-info, --on-warning, --on-danger or --surface (the text of a grey fill)');
    }

    public function test_the_hover_of_a_button_is_a_token_that_moves_away_from_its_text_not_a_mix_toward_it(): void
    {
        $bad = [];
        foreach (self::SHEETS as $path) {
            $css = $this->sheet($path);
            if (preg_match_all('/color-mix\(\s*in srgb\s*,\s*var\(--btn-(?:accent|danger|warning|success)-(?:bg|hover)\)\s*\d+%\s*,\s*var\(--(?:on-btn-[a-z]+|shadow-ink)\)/', $css, $m)) {
                $bad[$path] = $m[0];
            }
        }

        $this->assertSame([], $bad, 'the hover and pressed fills are --btn-*-hover and --btn-accent-active (PanelTheme::away)');
    }

    public function test_a_chip_is_read_in_the_text_of_its_tone_not_in_the_raw_tone(): void
    {
        $css = $this->sheet('resources/views/css/theme-token-values.blade.php');

        foreach (['success', 'danger', 'warning', 'info'] as $tone) {
            $this->assertMatchesRegularExpression('/--chip-' . $tone . '-fg:\s*var\(--' . $tone . '-text\)/', $css);
        }
    }

    /**
     * A tone written as text is its text token (--success-text ...): the raw tone is a fill, 2.6:1 (success) and 3.4:1 (warning) on the card in the
     * light look and 3.0:1 (danger) in the dark one. The done step of a wizard wore --success on its own tint at 2.5:1.
     */
    public function test_no_rule_prints_text_in_a_raw_tone(): void
    {
        $bad = [];
        foreach (self::SHEETS as $path) {
            foreach ($this->rules($this->sheet($path)) as [$selector, $body]) {
                if (preg_match('/(?<![\w-])color\s*:\s*var\(--(?:accent|success|danger|warning|info)\)/', $body)) {
                    $bad[] = "$path: " . preg_replace('/\s+/', ' ', $selector);
                }
            }
        }

        $this->assertSame([], $bad, 'use --accent-text, --success-text, --danger-text, --warning-text or --info-text (the tone moved until it reads on every surface and on its own tint)');
    }

    public function test_a_hint_is_the_muted_text_and_is_not_faded_into_the_card(): void
    {
        $hints = array_filter($this->rules($this->sheet('public/css/panel-kit.css')), fn (array $r): bool => str_contains($r[0], '.pnl-notifprev__title.is-hint'));

        $this->assertCount(1, $hints);
        [, $body] = array_values($hints)[0];
        $this->assertStringContainsString('color:var(--text-muted)', $body, 'the hint of an empty notification preview is the muted text (4.5:1 on the card by PanelTheme)');
        $this->assertStringNotContainsString('opacity', $body, 'a fade takes the muted text to 3.4:1');
    }

    public function test_the_done_step_wears_the_chip_pair_of_its_tone(): void
    {
        $dot = array_filter($this->rules($this->sheet('public/css/panel-kit.css')), fn (array $r): bool => preg_replace('/\s+/', '', $r[0]) === '.pnl-steps__item.is-done.pnl-steps__dot');

        $this->assertCount(1, $dot);
        [, $body] = array_values($dot)[0];
        $this->assertStringContainsString('background:var(--chip-success-bg)', $body);
        $this->assertStringContainsString('color:var(--chip-success-fg)', $body);
    }

    public function test_the_tokens_worked_out_from_a_look_are_declared_on_every_element_that_wears_one(): void
    {
        $six = ['primary' => '#047857', 'secondary' => '#1D4ED8', 'background' => '#F6F8FC', 'card' => '#FFFFFF', 'text' => '#0B1020', 'header' => '#FFFFFF'];
        foreach ($six as $role => $hex) {
            DB::table('settings')->updateOrInsert(['key' => PanelColors::key($role)], ['value' => $hex]);
        }
        $css = view('css.theme-token-values')->render();

        $values = strpos($css, ':root, .light-mode {');
        $dark = strpos($css, 'html.dark-mode, .dark-mode {');
        $derived = strpos($css, ':root, .light-mode, .dark-mode {');
        $differs = strrpos($css, 'html.dark-mode, .dark-mode {');

        $this->assertNotFalse($values);
        $this->assertNotFalse($derived, 'the tokens that are a var() of other tokens are declared on :root, .light-mode and .dark-mode');
        $this->assertTrue($values < $dark && $dark < $derived && $derived < $differs, 'values (light, dark), then the derived ones, then the ones that differ in the dark look');

        // a dark sample inside a light page re-reads its own surface, text and tone: the tints, hovers and chips are in the derived block
        $block = substr($css, $derived, $differs - $derived);
        foreach (['--accent-soft', '--row-even', '--chip-success-bg', '--tint-1', '--sidebar-hover', '--primary-color'] as $token) {
            $this->assertStringContainsString($token . ':', $block, $token);
        }
        // and the values themselves (a colour of the palette, a tone as text) are in the two value blocks, not in the derived one
        $this->assertStringContainsString('--accent-text:', substr($css, $values, $derived - $values));
        $this->assertStringNotContainsString('--accent-text:', $block);
    }
}
