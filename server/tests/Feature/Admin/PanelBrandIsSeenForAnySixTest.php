<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Support\PanelPalette;
use App\Support\PanelTheme;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The brand colour is what the panel's fills, pills and bars are drawn with: the primary button, the active page of the menu, a tab's line. A brand
 * colour that cannot be told from the page and the card (white on white: the identity the owner tried) draws nothing: the active item was the text
 * colour's lighter grey on no pill and no line (it looked disabled), the primary button was an outline like "Filters", Save and Cancel looked alike.
 * The owner changes the primary himself, so this is not an exception for white: whatever six is typed, the colour the panel carries the brand with is
 * told from the page and the card, and when the brand cannot be, the text colour carries it (the way the figures and the labels are already drawn).
 */
class PanelBrandIsSeenForAnySixTest extends TestCase
{
    /** the colour difference (CIE76) from which a fill is two different colours at a glance */
    private const SEEN = 20.0;

    /** @return array<string, array{0: array<string, string>}> a primary that is (nearly) the page, the card or the surface it sits on */
    public static function nearTheSurface(): array
    {
        $light = ['primary' => '#FFFFFF', 'secondary' => '#EEEEEE', 'background' => '#FFFFFF', 'card' => '#FFFFFF', 'text' => '#111111', 'header' => '#FFFFFF'];

        return [
            'white on white' => [$light],
            'a near-white grey on white' => [array_merge($light, ['primary' => '#F4F4F4'])],
            'the brand is the page' => [['primary' => '#F6F8FC', 'secondary' => '#1D4ED8', 'background' => '#F6F8FC', 'card' => '#FFFFFF', 'text' => '#0B1020', 'header' => '#FFFFFF']],
            'a very pale blue on a pale page' => [['primary' => '#EAF2FF', 'secondary' => '#1D4ED8', 'background' => '#F7FAFC', 'card' => '#FFFFFF', 'text' => '#0B1020', 'header' => '#FFFFFF']],
            'the brand is the card of a night-blue page' => [['primary' => '#1E293B', 'secondary' => '#A78BFA', 'background' => '#0F172A', 'card' => '#1E293B', 'text' => '#F1F5F9', 'header' => '#0B1220']],
            'black on a black page' => [['primary' => '#000000', 'secondary' => '#333333', 'background' => '#000000', 'card' => '#0A0A0A', 'text' => '#F5F5F5', 'header' => '#000000']],
        ];
    }

    /** @return array<string, array{0: array<string, string>}> a brand colour that is seen, pale or not: the panel keeps it as it is */
    public static function seen(): array
    {
        return [
            'the six a fresh install starts from' => [['primary' => '#047857', 'secondary' => '#1D4ED8', 'background' => '#F6F8FC', 'card' => '#FFFFFF', 'text' => '#0B1020', 'header' => '#FFFFFF']],
            'a yellow on cream' => [['primary' => '#FFD400', 'secondary' => '#FF8A00', 'background' => '#FFFBEA', 'card' => '#FFFFFF', 'text' => '#1F1A00', 'header' => '#FFF3B0']],
            'a red brand colour' => [['primary' => '#D32F2F', 'secondary' => '#FF7043', 'background' => '#FFF5F5', 'card' => '#FFFFFF', 'text' => '#2B0A0A', 'header' => '#FDECEC']],
            'a pastel green' => [['primary' => '#9AE6B4', 'secondary' => '#FBD38D', 'background' => '#F7FAFC', 'card' => '#FFFFFF', 'text' => '#2D3748', 'header' => '#EDF2F7']],
            'a night-blue page' => [['primary' => '#3B82F6', 'secondary' => '#A78BFA', 'background' => '#0F172A', 'card' => '#1E293B', 'text' => '#F1F5F9', 'header' => '#0B1220']],
        ];
    }

    /** @return array{0: float, 1: float, 2: float} L, a, b of a #RRGGBB colour (an independent copy of the calculation: the test does not use the code it tests) */
    private function lab(string $hex): array
    {
        $c = PanelPalette::rgb($hex);
        $lin = fn (int $v): float => ($v / 255) <= 0.04045 ? ($v / 255) / 12.92 : ((($v / 255) + 0.055) / 1.055) ** 2.4;
        [$r, $g, $bl] = [$lin($c[0]), $lin($c[1]), $lin($c[2])];
        $x = ($r * 0.4124564 + $g * 0.3575761 + $bl * 0.1804375) / 0.95047;
        $y = $r * 0.2126729 + $g * 0.7151522 + $bl * 0.0721750;
        $z = ($r * 0.0193339 + $g * 0.1191920 + $bl * 0.9503041) / 1.08883;
        $f = fn (float $t): float => $t > 216 / 24389 ? $t ** (1 / 3) : ((24389 / 27) * $t + 16) / 116;

        return [116 * $f($y) - 16, 500 * ($f($x) - $f($y)), 200 * ($f($y) - $f($z))];
    }

    /** CIE76 colour difference of two #RRGGBB colours */
    private function difference(string $a, string $b): float
    {
        [$l1, $a1, $b1] = $this->lab($a);
        [$l2, $a2, $b2] = $this->lab($b);

        return sqrt(($l1 - $l2) ** 2 + ($a1 - $a2) ** 2 + ($b1 - $b2) ** 2);
    }

    /** how much colour a #RRGGBB colour has (Lab chroma): 0 for a grey, 10 for a near-white with a tint, 85 for a yellow */
    private function chroma(string $hex): float
    {
        [, $a, $b] = $this->lab($hex);

        return sqrt($a ** 2 + $b ** 2);
    }

    private function ratio(string $a, string $b): float
    {
        return PanelPalette::contrast(PanelPalette::rgb($a), PanelPalette::rgb($b));
    }

    #[DataProvider('nearTheSurface')]
    public function test_a_brand_colour_that_cannot_be_told_from_the_page_is_carried_by_the_text_colour(array $six): void
    {
        foreach (PanelTheme::tokens($six) as $look => $t) {
            foreach (['--app-bg', '--surface'] as $surface) {
                $this->assertGreaterThanOrEqual(self::SEEN, $this->difference($t['--accent'], $t[$surface]), "$look: --accent ({$t['--accent']}) against $surface ({$t[$surface]})");
            }
        }
    }

    #[DataProvider('nearTheSurface')]
    public function test_the_active_item_the_tab_and_the_primary_button_show_for_any_six(array $six): void
    {
        foreach (PanelTheme::tokens($six) as $look => $t) {
            // the active item of the menu and the tab (their line, pill and text): PanelActiveItemIsSeenForAnySixTest
            $this->assertGreaterThanOrEqual(4.5, $this->ratio($t['--accent-text'], $t['--surface']), "$look: --accent-text on the card");

            // the primary button is told from the plain one ("Filters", "Cancel") and its text reads
            $this->assertGreaterThanOrEqual(self::SEEN, $this->difference($t['--accent'], $t['--surface-raised']), "$look: the primary button against the plain one");
            $this->assertGreaterThanOrEqual(4.5, $this->ratio($t['--on-btn-accent'], $t['--accent']), "$look: the text of the primary button");
            foreach (['--btn-accent-hover', '--btn-accent-active'] as $state) {
                $this->assertGreaterThanOrEqual(4.5, $this->ratio($t['--on-btn-accent'], $t[$state]), "$look: the text of the primary button, $state");
            }
            // a button that is the text colour answers the pointer: it is near-black or near-white with no lightness to move away from its text with,
            // and "away" left it a shade under the colour at rest (#111111 to #020202), so it looked dead under the pointer
            if ($t['--accent'] === $t['--text-primary']) {
                $this->assertGreaterThanOrEqual(6.0, $this->difference($t['--accent'], $t['--btn-accent-hover']), "$look: the primary button under the pointer");
                $this->assertGreaterThanOrEqual(10.0, $this->difference($t['--accent'], $t['--btn-accent-active']), "$look: the primary button pressed");
            }
        }
    }

    #[DataProvider('nearTheSurface')]
    public function test_the_brand_the_panel_carries_is_also_the_line_of_a_chart_and_the_edge_of_a_field(array $six): void
    {
        foreach (PanelTheme::tokens($six) as $look => $t) {
            $this->assertSame($t['--accent-edge'], $t['--chart-1'], "$look: the first chart colour");
            foreach (['--app-bg', '--surface'] as $surface) {
                $this->assertGreaterThanOrEqual(3.0, $this->ratio($t['--accent-edge'], $t[$surface]), "$look: --accent-edge on $surface");
            }
            $this->assertSame('transparent', $t['--accent-outline'], "$look: a fill that is told from the page is its own outline");
        }
    }

    /**
     * Not a list of colours somebody thought of: a primary that is the page, the card, or a step from one of them, on light pages and on dark ones, in any hue.
     * What the panel carries the brand with is told from the page and the card, and the primary button is told from the plain one and read, whatever six the
     * owner types (the active item: PanelActiveItemIsSeenForAnySixTest).
     */
    public function test_the_brand_is_carried_and_seen_for_a_spread_of_sixes_whose_primary_is_close_to_a_surface(): void
    {
        mt_srand(20261104);
        $at = fn (float $h, float $s, float $l): string => PanelPalette::hex(PanelPalette::fromHsl($h, $s, $l));
        for ($i = 0; $i < 40; $i++) {
            $h = (float) mt_rand(0, 359);
            $lightPage = mt_rand(0, 2) > 0;
            $bg = $lightPage ? $at($h, mt_rand(0, 25) / 100, mt_rand(90, 100) / 100) : $at($h, mt_rand(0, 40) / 100, mt_rand(2, 14) / 100);
            $card = $lightPage ? '#FFFFFF' : $at($h, mt_rand(0, 40) / 100, mt_rand(8, 20) / 100);
            $text = $lightPage ? $at($h, mt_rand(0, 40) / 100, mt_rand(4, 20) / 100) : $at($h, mt_rand(0, 40) / 100, mt_rand(88, 98) / 100);
            [$bh, $bs, $bl] = PanelPalette::hsl(PanelPalette::rgb([$bg, $card][mt_rand(0, 1)]));
            $six = [
                'primary' => $at($bh + mt_rand(-6, 6), max(0, min(1, $bs + mt_rand(-5, 5) / 100)), max(0, min(1, $bl + mt_rand(-8, 8) / 100))),
                'secondary' => $at(fmod($h + 180, 360), 0.5, 0.5),
                'background' => $bg, 'card' => $card, 'text' => $text, 'header' => $bg,
            ];
            foreach (PanelTheme::tokens($six) as $look => $t) {
                $label = "set $i " . json_encode($six) . " $look";
                foreach (['--app-bg', '--surface'] as $surface) {
                    $this->assertGreaterThanOrEqual(self::SEEN, $this->difference($t['--accent'], $t[$surface]), "$label: --accent against $surface");
                }
                $this->assertGreaterThanOrEqual(self::SEEN, $this->difference($t['--accent'], $t['--surface-raised']), "$label: the primary button against the plain one");
                foreach (['--accent', '--btn-accent-hover', '--btn-accent-active'] as $fill) {
                    $this->assertGreaterThanOrEqual(4.5, $this->ratio($t['--on-btn-accent'], $t[$fill]), "$label: the text of the primary button on $fill");
                }
            }
        }
    }

    /** @return array<string, array{0: array<string, string>}> */
    public static function everySix(): array
    {
        return array_merge(self::nearTheSurface(), self::seen());
    }

    /**
     * The default logo tile (the brand's letter: 32px in the menu bar, 120px on the download page) is the brand fill with a letter that reads on it, told
     * from the bar it sits on.
     */
    #[DataProvider('everySix')]
    public function test_the_default_logo_tile_reads_and_is_told_from_the_bar_for_any_six(array $six): void
    {
        foreach (PanelTheme::tokens($six) as $look => $t) {
            $this->assertGreaterThanOrEqual(4.5, $this->ratio($t['--on-logo'], $t['--logo-bg']), "$look: the letter of the tile ({$t['--on-logo']} on {$t['--logo-bg']})");
            $this->assertGreaterThanOrEqual(self::SEEN, $this->difference($t['--logo-bg'], $t['--surface']), "$look: the tile against the bar");
        }
    }

    /**
     * A solid white tile on a dark bar was 17:1 on the card (the white identity's): a colourless pale fill (white, a near-white with a tint, a silver) is
     * dimmed to 7:1, a fill with a colour in it is not. (HSL saturation cannot tell them apart: a near-white blue is 100% saturated.)
     */
    #[DataProvider('everySix')]
    public function test_a_colourless_pale_tile_does_not_glare_on_a_dark_page_and_a_coloured_one_is_left_alone(array $six): void
    {
        $t = PanelTheme::tokens($six)['dark'];

        if ($this->chroma($t['--accent']) < 15.0) {
            $this->assertLessThanOrEqual(7.05, $this->ratio($t['--logo-bg'], $t['--surface']), "a colourless tile ({$t['--accent']}) on the dark card");
            $this->assertNotSame('#FFFFFF', $t['--logo-bg']);
        } else {
            $this->assertSame($t['--accent'], $t['--logo-bg'], 'a tile with a colour in it is the brand as it is');
        }
    }

    #[DataProvider('everySix')]
    public function test_the_tile_is_the_brand_fill_in_the_light_look(array $six): void
    {
        $t = PanelTheme::tokens($six)['light'];

        $this->assertSame($t['--accent'], $t['--logo-bg']);
        $this->assertSame($t['--accent-contrast'], $t['--on-logo']);
    }

    public function test_both_default_logo_tiles_read_the_tile_tokens(): void
    {
        $shell = (string) file_get_contents(dirname(__DIR__, 3) . '/public/css/panel-shell.css');
        $download = (string) file_get_contents(dirname(__DIR__, 3) . '/public/css/pages/deeplink.css');

        $this->assertMatchesRegularExpression('/\.main-header \.logo-letter \{[^}]*background: var\(--logo-bg\);[^}]*color: var\(--on-logo\);/', $shell, 'the 32px tile of the menu bar');
        $this->assertMatchesRegularExpression('/\.app-logo \{[^}]*background: var\(--logo-bg\);[^}]*color: var\(--on-logo\);/', $download, 'the 120px tile of the download page');
    }

    #[DataProvider('seen')]
    public function test_a_brand_colour_that_is_seen_is_the_palettes_own_in_both_looks(array $six): void
    {
        $palette = PanelPalette::compute($six);
        foreach (PanelTheme::tokens($six) as $look => $t) {
            $this->assertSame($palette[$look]['primary'], $t['--accent'], "$look: --accent");
            $this->assertSame($palette[$look]['on_primary'], $t['--accent-contrast'], "$look: --accent-contrast");
            $this->assertSame($palette[$look]['primary_edge'], $t['--accent-edge'], "$look: --accent-edge");
        }
    }
}
