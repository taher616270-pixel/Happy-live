<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Support\PanelPalette;
use App\Support\PanelTheme;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PanelCssReader as Css;
use Tests\TestCase;

/**
 * The item the admin is on (the page of the menu, a tab, a selected card or row) is shown by a line, a pill and a text, all of the brand colour. On a pale
 * brand colour (a pastel green, a yellow) the three of them were the brand colour's own tokens and showed nothing: a strip and a tab's underline at 1.4:1 on the
 * page, a pill (12% of the brand colour) at 1.05:1 on a white bar, and a text that is the least the brand colour reads (4.3:1 to 5.2:1 on that pill, paler than
 * the secondary text beside it), so the active item of the menu looked disabled. The owner changes the primary himself: whatever six is typed, the item the
 * admin is on is seen.
 *
 * What the stylesheets paint is read from the rules as they are written (Tests\Support\PanelCssReader: var() of a token, color-mix() of two colours) and
 * measured on the real tokens of a six, so a rule that goes back to a token that does not show fails here with its number, and so does a token that stops
 * leaving the item seen.
 */
class PanelActiveItemIsSeenForAnySixTest extends TestCase
{
    /** WCAG 1.4.11: a line that shows a state is 3:1 on what it is drawn on */
    private const LINE = 3.0;

    /** the least a pill is told from the surface it sits on */
    private const PILL = 1.12;

    /** the text of the active item on its pill (AAA) */
    private const TEXT = 7.0;

    /** the surfaces a pill sits on: the bar of the menu, the card, the page */
    private const SITS = ['--sidebar-bg', '--surface', '--app-bg'];

    /** the stylesheet, the rule of the active item and the rule of its strip */
    private const MENUS = [
        'the menu of the shell' => ['public/css/panel-shell.css', '.crs-link.active', '.crs-link.active::before'],
        'the menu of the kit' => ['public/css/panel-kit.css', '.pnl-nav__item.is-active', '.pnl-nav__item.is-active::before'],
    ];

    /** the sheets that draw the states of the panel's items (the Modules draw their own) */
    private const SHEETS = [
        'public/css/panel-shell.css', 'public/css/panel-kit.css', 'public/css/panel-engine.css', 'public/css/panel-widgets.css', 'public/css/engine-skin.css',
        'public/css/pages/login.css', 'resources/views/css/panel-table.blade.php', 'resources/views/css/theme-tokens.blade.php',
    ];

    /** a state rule that is none of the three: the selector => why (a count on the card colour, inside the solid pill of a legacy nav) */
    private const NOT_THE_ITEM = [
        '.nav-pills>.active>a>.badge' => 'the count of the solid active pill: the brand text on the card colour, 4.5:1',
        '.pnl-switch input:checked+i::after' => 'the tick inside a switched-on switch: drawn on the switch track (--switch-on), not an item of a menu or a list',
        '.pnl-switch input:focus-visible+i' => 'the focus ring of a switch: the kit spec (PanelSwitchKitTest::test_the_kit_css_is_the_spec) fixes it at var(--accent), it is no active item',
    ];

    /** a rule of the state of an item: the page the admin is on, a chosen option, an open or a focused field */
    private const STATE = '/\.active\b|\.is-active\b|\.is-current\b|\.is-selected\b|\.is-open\b|\.has-value\b|:checked|:focus(?:-within|-visible)?\b|aria-(?:pressed|selected|expanded|current)|\.checked\b|\.open\b/';

    /** the part of them that says "this is the one": a pill and a text are drawn for these, not for a hover or a focus */
    private const SELECTED = '/\.active\b|\.is-active\b|\.is-current\b|\.is-selected\b|\.has-value\b|:checked|aria-(?:pressed|selected|current)\b/';

    /** @return array<string, array{0: array<string, string>}> a brand colour too pale to be seen as a line: a pastel, a yellow, a sky blue, a green-yellow, a silver, a mint */
    public static function paleBrands(): array
    {
        return [
            'a pastel green' => [['primary' => '#9AE6B4', 'secondary' => '#FBD38D', 'background' => '#F7FAFC', 'card' => '#FFFFFF', 'text' => '#2D3748', 'header' => '#EDF2F7']],
            'a yellow on cream' => [['primary' => '#FFD400', 'secondary' => '#1D4ED8', 'background' => '#FFF6DC', 'card' => '#FFFFFF', 'text' => '#0B1020', 'header' => '#FFFFFF']],
            'a yellow on a pale yellow page' => [['primary' => '#FFD400', 'secondary' => '#FF8A00', 'background' => '#FFFBEA', 'card' => '#FFFFFF', 'text' => '#1F1A00', 'header' => '#FFF3B0']],
            'a sky blue' => [['primary' => '#90CDF4', 'secondary' => '#1D4ED8', 'background' => '#F7FAFC', 'card' => '#FFFFFF', 'text' => '#2D3748', 'header' => '#FFFFFF']],
            'a green-yellow' => [['primary' => '#E6F598', 'secondary' => '#1D4ED8', 'background' => '#FFFFFF', 'card' => '#FFFFFF', 'text' => '#0B1020', 'header' => '#FFFFFF']],
            'a silver, 3:1 on white at best' => [['primary' => '#959595', 'secondary' => '#1D4ED8', 'background' => '#FFFFFF', 'card' => '#FFFFFF', 'text' => '#0B1020', 'header' => '#FFFFFF']],
            'a pale yellow with a pure black text' => [['primary' => '#FFD400', 'secondary' => '#1D4ED8', 'background' => '#FFFFFF', 'card' => '#FFFFFF', 'text' => '#000000', 'header' => '#FFFFFF']],
            'a mint no tint of which is seen' => [['primary' => '#CCFFCC', 'secondary' => '#1D4ED8', 'background' => '#FFFFFF', 'card' => '#FFFFFF', 'text' => '#0B1020', 'header' => '#FFFFFF']],
        ];
    }

    /** @return array<string, array{0: array<string, string>}> a brand colour that is a line and a pill already: the six a fresh install starts from, a red, a blue on a night-blue page */
    public static function seenBrands(): array
    {
        return [
            'the six a fresh install starts from' => [['primary' => '#047857', 'secondary' => '#1D4ED8', 'background' => '#F6F8FC', 'card' => '#FFFFFF', 'text' => '#0B1020', 'header' => '#FFFFFF']],
            'a red brand colour' => [['primary' => '#DC2626', 'secondary' => '#1D4ED8', 'background' => '#F6F8FC', 'card' => '#FFFFFF', 'text' => '#0B1020', 'header' => '#FFFFFF']],
            'a night-blue page' => [['primary' => '#3B82F6', 'secondary' => '#A78BFA', 'background' => '#0F172A', 'card' => '#1E293B', 'text' => '#F1F5F9', 'header' => '#0B1220']],
        ];
    }

    /** @return array<string, array{0: array<string, string>}> a primary that is the page or the card (the text colour carries the brand) */
    public static function nearTheSurface(): array
    {
        return [
            'white on white' => [['primary' => '#FFFFFF', 'secondary' => '#EEEEEE', 'background' => '#FFFFFF', 'card' => '#FFFFFF', 'text' => '#111111', 'header' => '#FFFFFF']],
            'a very pale blue on a pale page' => [['primary' => '#EAF2FF', 'secondary' => '#1D4ED8', 'background' => '#F7FAFC', 'card' => '#FFFFFF', 'text' => '#0B1020', 'header' => '#FFFFFF']],
            'the brand is the card of a night-blue page' => [['primary' => '#1E293B', 'secondary' => '#A78BFA', 'background' => '#0F172A', 'card' => '#1E293B', 'text' => '#F1F5F9', 'header' => '#0B1220']],
        ];
    }

    /** @return array<string, array{0: array<string, string>}> */
    public static function everySix(): array
    {
        return array_merge(self::paleBrands(), self::seenBrands(), self::nearTheSurface());
    }

    private function ratio(string $a, string $b): float
    {
        return PanelPalette::contrast(PanelPalette::rgb($a), PanelPalette::rgb($b));
    }

    /** the opaque colour a declaration of a rule paints, over a surface */
    private function paint(array $rule, string $property, array $t, array $derived, string $over, string $label): string
    {
        $this->assertArrayHasKey($property, $rule, "$label: the rule declares $property");
        $colour = Css::paint($rule[$property], $t, $derived, $over);
        $this->assertNotNull($colour, "$label: $property ({$rule[$property]}) is a colour the tokens give");

        return $colour;
    }

    /**
     * The page of the menu: its pill is seen on the bar, the card and the page, its text reads 7:1 on that pill and not worse than the secondary text does, and
     * its strip is a line (3:1) on the bar and on the page. Both menus (the shell's and the kit's) wear the same.
     */
    #[DataProvider('everySix')]
    public function test_the_page_of_the_menu_is_a_line_a_pill_and_a_text_that_are_seen(array $six): void
    {
        foreach (PanelTheme::tokens($six) as $look => $t) {
            $derived = Css::derived($look);
            foreach (self::MENUS as $name => [$sheet, $item, $strip]) {
                $label = "$look, $name";
                $rule = Css::declarations($sheet, $item);
                $stripRule = Css::declarations($sheet, $strip);
                foreach (self::SITS as $surface) {
                    $pill = $this->paint($rule, 'background', $t, $derived, $t[$surface], "$label over $surface");
                    $this->assertGreaterThanOrEqual(self::PILL, $this->ratio($pill, $t[$surface]), "$label: the pill ($pill) on $surface");
                    $ink = $this->paint($rule, 'color', $t, $derived, $pill, "$label over $surface");
                    $this->assertGreaterThanOrEqual(self::TEXT, $this->ratio($ink, $pill), "$label: the text ($ink) on the pill ($pill) over $surface");
                    if ($surface !== '--app-bg') {
                        $this->assertGreaterThanOrEqual($this->ratio($t['--text-secondary'], $pill), $this->ratio($ink, $pill), "$label: the text is not paler than the secondary text on the pill over $surface");
                    }
                }
                $line = $this->paint($stripRule, 'background', $t, $derived, $t['--sidebar-bg'], "$label strip");
                foreach (['--sidebar-bg', '--app-bg'] as $surface) {
                    $this->assertGreaterThanOrEqual(self::LINE, $this->ratio($line, $t[$surface]), "$label: the strip ($line) on $surface");
                }
            }
        }
    }

    /** The tab the admin is on: its underline is a line (3:1) on the page and on the card, its text reads 7:1 there. */
    #[DataProvider('everySix')]
    public function test_the_active_tab_is_a_line_and_a_text_that_are_seen(array $six): void
    {
        $rule = Css::declarations('public/css/panel-kit.css', '.pnl-tab.is-active');
        foreach (PanelTheme::tokens($six) as $look => $t) {
            $derived = Css::derived($look);
            foreach (['--app-bg', '--surface'] as $surface) {
                $line = $this->paint($rule, 'border-bottom-color', $t, $derived, $t[$surface], "$look tab");
                $this->assertGreaterThanOrEqual(self::LINE, $this->ratio($line, $t[$surface]), "$look: the underline ($line) on $surface");
                $ink = $this->paint($rule, 'color', $t, $derived, $t[$surface], "$look tab");
                $this->assertGreaterThanOrEqual(self::TEXT, $this->ratio($ink, $t[$surface]), "$look: the tab's text ($ink) on $surface");
            }
        }
    }

    /**
     * A brand colour that is a line and a pill already is left as it is: the pill is the 12% tint of the brand colour (18% in the dark look) and the line is the
     * brand colour. Its text is the brand colour as text unless that does not read 7:1 on the pill and as well as the secondary text does (the light look of a
     * night-blue page: 6.8:1), and then it is moved, no further than that.
     */
    #[DataProvider('seenBrands')]
    public function test_a_brand_colour_that_already_shows_keeps_its_soft_tint_and_its_line_and_moves_its_text_only_when_it_does_not_read(array $six): void
    {
        foreach (PanelTheme::tokens($six) as $look => $t) {
            $this->assertSame($t['--accent'], $t['--accent-pill-tone'], "$look: the pill is a tint of the brand colour");
            $this->assertSame($look === 'dark' ? '18%' : '12%', $t['--accent-pill-share'], "$look: the share of the soft tint");
            $this->assertSame($t['--accent'], $t['--accent-edge'], "$look: the line is the brand colour");

            $pill = PanelPalette::hex(PanelPalette::mix(PanelPalette::rgb($t['--sidebar-bg']), PanelPalette::rgb($t['--accent']), (int) $t['--accent-pill-share'] / 100));
            $reads = $this->ratio($t['--accent-text'], $pill) >= max(self::TEXT, $this->ratio($t['--text-secondary'], $pill));
            if ($reads) {
                $this->assertSame($t['--accent-text'], $t['--active-text'], "$look: the brand text already reads on the pill, it is left as it is");
            } else {
                $this->assertNotSame($t['--accent-text'], $t['--active-text'], "$look: the brand text does not read on the pill, it is moved");
            }
        }
    }

    /** What every dark look keeps, for every six: a dark page shows the brand colour as it is (lifted until it stands out), as a line and as a 18% pill. */
    #[DataProvider('everySix')]
    public function test_the_dark_look_keeps_its_tint_its_line_and_its_text_for_any_six(array $six): void
    {
        $t = PanelTheme::tokens($six)['dark'];

        $this->assertSame('18%', $t['--accent-pill-share']);
        $this->assertSame($t['--accent'], $t['--accent-pill-tone']);
        $this->assertSame($t['--accent-text'], $t['--active-text']);
    }

    /**
     * A pale brand colour: the line is its edge colour, and the pill is a stronger tint of the brand colour than the 12% of a soft tint (or a tint of its edge
     * colour when no tint of the brand colour is seen). The text is whatever reads on that pill (the menu test measures it): the brand colour as text when it
     * does, as a silver's does.
     */
    #[DataProvider('paleBrands')]
    public function test_a_pale_brand_colour_is_a_line_through_its_edge_and_a_pill_through_a_stronger_tint(array $six): void
    {
        $t = PanelTheme::tokens($six)['light'];

        $this->assertNotSame($t['--accent'], $t['--accent-edge'], 'the brand colour is too pale to be a line: its edge colour is');
        if ($t['--accent-pill-tone'] === $t['--accent']) {
            $this->assertGreaterThan(12, (int) $t['--accent-pill-share'], 'a stronger tint than the 12% of a soft tint');
        } else {
            $this->assertSame($t['--accent-edge'], $t['--accent-pill-tone'], 'no tint of the brand colour is seen: the pill is made of its edge colour');
        }
    }

    /** A brand colour so pale that no tint of it is seen (a mint is 1.09:1 on white even as a solid fill): its pill is made of its edge colour instead. */
    public function test_a_brand_colour_no_tint_of_which_is_seen_makes_its_pill_of_its_edge_colour(): void
    {
        $t = PanelTheme::tokens(self::paleBrands()['a mint no tint of which is seen'][0])['light'];

        $this->assertSame($t['--accent-edge'], $t['--accent-pill-tone']);
        $pill = PanelPalette::hex(PanelPalette::mix(PanelPalette::rgb($t['--sidebar-bg']), PanelPalette::rgb($t['--accent-pill-tone']), (int) $t['--accent-pill-share'] / 100));
        $this->assertGreaterThanOrEqual(self::PILL, $this->ratio($pill, $t['--sidebar-bg']));
    }

    /** The pill is the tone at the share, as the token file writes it: what the browser draws is what the calculation measured (a step of the browser's rounding apart). */
    #[DataProvider('everySix')]
    public function test_the_pill_the_browser_draws_is_the_one_the_calculation_measured(array $six): void
    {
        foreach (PanelTheme::tokens($six) as $look => $t) {
            $derived = Css::derived($look);
            foreach (self::SITS as $surface) {
                $drawn = Css::paint('var(--accent-pill)', $t, $derived, $t[$surface]);
                $worked = PanelPalette::hex(PanelPalette::mix(PanelPalette::rgb($t[$surface]), PanelPalette::rgb($t['--accent-pill-tone']), (int) $t['--accent-pill-share'] / 100));
                foreach ([1, 3, 5] as $at) {
                    $this->assertEqualsWithDelta(hexdec(substr($worked, $at, 2)), hexdec(substr((string) $drawn, $at, 2)), 1, "$look: the pill over $surface ($worked worked, $drawn drawn)");
                }
            }
        }
    }

    /**
     * Not a list of colours somebody thought of: sixes of every hue on light pages and on dark ones, half of them with a pale primary. The line, the pill and the
     * text are seen on every surface they sit on, whatever the owner types.
     */
    public function test_the_active_item_is_seen_for_a_spread_of_sixes(): void
    {
        mt_srand(20261105);
        $at = fn (float $h, float $s, float $l): string => PanelPalette::hex(PanelPalette::fromHsl($h, $s, $l));
        for ($i = 0; $i < 60; $i++) {
            $h = (float) mt_rand(0, 359);
            $lightPage = mt_rand(0, 2) > 0;
            $six = [
                'primary' => mt_rand(0, 1) ? $at($h, mt_rand(30, 100) / 100, mt_rand(70, 92) / 100) : $at($h, mt_rand(0, 100) / 100, mt_rand(15, 90) / 100),
                'secondary' => $at(fmod($h + 150, 360), 0.6, 0.5),
                'background' => $lightPage ? $at($h, mt_rand(0, 40) / 100, mt_rand(90, 100) / 100) : $at($h, mt_rand(0, 40) / 100, mt_rand(2, 10) / 100),
                'card' => $lightPage ? '#FFFFFF' : $at($h, mt_rand(0, 40) / 100, mt_rand(6, 14) / 100),
                'text' => $lightPage ? $at($h, mt_rand(0, 40) / 100, mt_rand(4, 20) / 100) : $at($h, mt_rand(0, 40) / 100, mt_rand(88, 98) / 100),
                'header' => '#FFFFFF',
            ];
            foreach (PanelTheme::tokens($six) as $look => $t) {
                $label = "set $i " . json_encode($six) . " $look";
                foreach (self::SITS as $surface) {
                    $this->assertGreaterThanOrEqual(self::LINE, $this->ratio($t['--accent-edge'], $t[$surface]), "$label: the line on $surface");
                    $pill = PanelPalette::hex(PanelPalette::mix(PanelPalette::rgb($t[$surface]), PanelPalette::rgb($t['--accent-pill-tone']), (int) $t['--accent-pill-share'] / 100));
                    $this->assertGreaterThanOrEqual(self::PILL, $this->ratio($pill, $t[$surface]), "$label: the pill on $surface");
                    $this->assertGreaterThanOrEqual(self::TEXT, $this->ratio($t['--active-text'], $pill), "$label: the text on the pill over $surface");
                    if ($surface !== '--app-bg') {
                        $this->assertGreaterThanOrEqual($this->ratio($t['--text-secondary'], $pill), $this->ratio($t['--active-text'], $pill), "$label: not paler than the secondary text on the pill over $surface");
                    }
                    $this->assertGreaterThanOrEqual(4.5, $this->ratio($t['--active-text'], $t[$surface]), "$label: the text on $surface");
                }
            }
        }
    }

    /**
     * A state of an item is drawn with the tokens that show for any brand colour, in every stylesheet of the panel: its line (a border, a ring, a strip) is
     * --accent-edge, not the raw brand colour (1.4:1 on the page for a pastel green), its pill --accent-pill, not the soft tint (1.05:1), its text --active-text,
     * not the brand colour as text. A rule that is a fill of the brand colour (var(--accent) itself or a button's: a button, a pager's page) has the fill for
     * its own outline; the pill, the soft tint and the edge colour are not a fill.
     */
    public function test_no_state_of_an_item_is_drawn_with_the_raw_brand_colour_the_soft_tint_or_the_brand_text(): void
    {
        $bad = [];
        foreach (self::SHEETS as $path) {
            preg_match_all('/([^{}]+)\{([^{}]*)\}/', Css::sheet($path), $rules, PREG_SET_ORDER);
            foreach ($rules as [, $selector, $body]) {
                $selector = trim((string) preg_replace('/\s+/', ' ', $selector));
                if (! preg_match(self::STATE, $selector) || isset(self::NOT_THE_ITEM[$selector])) {
                    continue;
                }
                $declared = [];
                foreach (explode(';', $body) as $declaration) {
                    if (str_contains($declaration, ':')) {
                        [$property, $value] = explode(':', $declaration, 2);
                        $declared[strtolower(trim($property))] = trim($value);
                    }
                }
                $pseudo = (bool) preg_match('/::?(?:before|after)\b/', $selector);
                $fill = false;
                foreach (['background', 'background-color', 'background-image'] as $property) {
                    $fill = $fill || preg_match('/var\(--(?:accent(?=[,)])|btn-accent)/', $declared[$property] ?? '');
                }
                $selected = (bool) preg_match(self::SELECTED, $selector);
                foreach ($declared as $property => $value) {
                    $line = preg_match('/^(?:border(?:-[a-z]+)*|outline(?:-color)?|box-shadow)$/', $property) && preg_match('/var\(--accent\)/', $value);
                    $strip = $pseudo && in_array($property, ['background', 'background-color'], true) && preg_match('/var\(--accent\)/', $value);
                    $pill = $selected && in_array($property, ['background', 'background-color'], true) && str_contains($value, 'var(--accent-soft');
                    $text = $selected && ! $pseudo && $property === 'color' && str_contains($value, 'var(--accent-text') && ! str_contains($value, '--active-text');
                    if (($line && ! $fill) || $strip || $pill || $text) {
                        $bad[] = "$path: $selector { $property: $value }";
                    }
                }
            }
        }

        $this->assertSame([], $bad, 'a line is --accent-edge, a pill --accent-pill, the text of the active item --active-text');
    }

    public function test_the_token_file_works_the_pill_out_of_its_tone_and_its_share(): void
    {
        $css = Css::sheet('resources/views/css/theme-token-values.blade.php');

        $this->assertSame(1, substr_count($css, '--accent-pill:'), 'defined once');
        $this->assertStringContainsString('--accent-pill:       color-mix(in srgb, var(--accent-pill-tone) var(--accent-pill-share), transparent);', $css);
        $this->assertStringContainsString('--accent-soft:       color-mix(in srgb, var(--accent) 12%, transparent);', $css, 'the soft tint stays the soft tint (a badge, an alert, an icon tile)');
    }
}
