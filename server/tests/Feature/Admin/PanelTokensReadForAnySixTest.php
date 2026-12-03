<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Support\PanelPalette;
use App\Support\PanelTheme;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The tokens the panel's stylesheet reads text, outlines and chart lines with are seen whatever six an admin chooses: a pale brand colour (a yellow
 * on cream) must not give a 1.4:1 chart line, a focus border that vanishes, or muted text that is only 3:1 (the colours of the screens it paints are
 * the app's palette; the calculation is what keeps them readable).
 */
class PanelTokensReadForAnySixTest extends TestCase
{
    private const DEFAULT = ['primary' => '#047857', 'secondary' => '#1D4ED8', 'background' => '#F6F8FC', 'card' => '#FFFFFF', 'text' => '#0B1020', 'header' => '#FFFFFF'];

    /** @return array<string, array{0: array<string, string>}> (a data provider runs before the application boots: the sixes are written here) */
    public static function sixes(): array
    {
        return [
            'the six a fresh install starts from' => [self::DEFAULT],
            'a pale brand colour on a cream page' => [array_merge(self::DEFAULT, ['primary' => '#FFD400', 'background' => '#FFF6DC'])],
            'a red brand colour' => [array_merge(self::DEFAULT, ['primary' => '#DC2626'])],
            'a dark identity' => [array_merge(self::DEFAULT, ['primary' => '#7C3AED', 'secondary' => '#F59E0B', 'background' => '#101820', 'card' => '#1B2733', 'text' => '#F2F4F6', 'header' => '#101820'])],
            'a pastel brand colour' => [['primary' => '#9AE6B4', 'secondary' => '#FBD38D', 'background' => '#F7FAFC', 'card' => '#FFFFFF', 'text' => '#2D3748', 'header' => '#EDF2F7']],
            'a night-blue page' => [['primary' => '#3B82F6', 'secondary' => '#A78BFA', 'background' => '#0F172A', 'card' => '#1E293B', 'text' => '#F1F5F9', 'header' => '#0B1220']],
            'white on white' => [['primary' => '#FFFFFF', 'secondary' => '#EEEEEE', 'background' => '#FFFFFF', 'card' => '#FFFFFF', 'text' => '#111111', 'header' => '#FFFFFF']],
        ];
    }

    private function ratio(string $a, string $b): float
    {
        return PanelPalette::contrast(PanelPalette::rgb($a), PanelPalette::rgb($b));
    }

    #[DataProvider('sixes')]
    public function test_the_muted_text_reaches_four_and_a_half_on_every_surface_it_sits_on(array $six): void
    {
        foreach (PanelTheme::tokens($six) as $look => $t) {
            foreach (['--app-bg', '--surface', '--surface-raised', '--surface-sunken'] as $surface) {
                $this->assertGreaterThanOrEqual(4.5, $this->ratio($t['--text-muted'], $t[$surface]), "$look --text-muted on $surface");
            }
        }
    }

    #[DataProvider('sixes')]
    public function test_the_brand_line_and_the_first_chart_colour_are_seen_on_the_page_and_the_card(array $six): void
    {
        foreach (PanelTheme::tokens($six) as $look => $t) {
            $this->assertSame($t['--accent-edge'], $t['--chart-1'], "$look: the first chart colour is the brand colour as it is seen");
            foreach (['--app-bg', '--surface'] as $surface) {
                $this->assertGreaterThanOrEqual(3.0, $this->ratio($t['--accent-edge'], $t[$surface]), "$look --accent-edge on $surface");
            }
        }
    }

    #[DataProvider('sixes')]
    public function test_the_initials_avatar_fills_are_read_by_the_light_letter(array $six): void
    {
        foreach (PanelTheme::tokens($six) as $look => $t) {
            for ($i = 1; $i <= 8; $i++) {
                $this->assertGreaterThanOrEqual(4.5, $this->ratio($t['--on-color'], $t['--av-' . $i]), "$look --av-$i under --on-color");
            }
        }
    }

    /**
     * Every flat fill a button, badge, label, alert or box header wears: the text on it reaches 4.5:1 at rest, and the fill with the pointer over it (or
     * pressed) never reads worse than at rest (it moves away from its text; mixing it toward the text made the dark danger button 3.7:1).
     */
    private function assertFills(array $t, string $label): void
    {
        $fills = [
            'accent' => ['--on-btn-accent', '--accent', ['--btn-accent-hover', '--btn-accent-active']],
            'danger' => ['--on-danger', '--danger', ['--btn-danger-hover']],
            'warning' => ['--on-warning', '--warning', ['--btn-warning-hover']],
            'success' => ['--on-success', '--success', []],
            'info' => ['--on-info', '--info', []],
        ];
        foreach ($fills as $tone => [$on, $fill, $states]) {
            $rest = $this->ratio($t[$on], $t[$fill]);
            $this->assertGreaterThanOrEqual(4.5, $rest, "$label: $on on $fill");
            // a fill that is pure white or pure black has no way to move away from its text: it moves the other way, and keeps 4.5:1
            $atTheEnd = in_array(strtoupper($t[$fill]), ['#FFFFFF', '#000000'], true);
            // the brand when it cannot be told from the page is the text colour (PanelTheme::look): a near-black fill with next to no lightness to move away
            // with. Under the pointer it moves toward the card, so it may read less than at rest (18.9:1 for white on #111111) but never under 7:1
            $isInk = $tone === 'accent' && strtoupper($t[$fill]) === strtoupper($t['--text-primary']);
            foreach ($states as $state) {
                $floor = $atTheEnd ? 4.5 : ($isInk ? min($rest - 0.01, 7.0) : $rest - 0.01);
                $this->assertGreaterThanOrEqual($floor, $this->ratio($t[$on], $t[$state]), "$label: $on on $state against at rest ($rest)");
            }
        }
        $this->assertSame($t['--on-btn-danger'], $t['--on-danger']);
        $this->assertSame($t['--on-btn-warning'], $t['--on-warning']);
        $this->assertSame($t['--on-btn-success'], $t['--on-success']);
    }

    /**
     * The ink every shadow, modal scrim and tooltip is made of (--shadow-ink) is a dark the light text reads on: a tooltip, the close button of the
     * image modal and the dots of a cover are --on-color on it. It was the page's text colour in the light look, which is light on a page that is dark
     * in the light look (night blue): the scrim behind a modal was light grey (#808692 on #0F172A) and the page text on it 3.3:1.
     */
    #[DataProvider('sixes')]
    public function test_the_ink_of_a_scrim_and_a_tooltip_is_a_dark_the_light_text_reads_on_for_any_six(array $six): void
    {
        foreach (PanelTheme::tokens($six) as $look => $t) {
            $this->assertGreaterThanOrEqual(4.5, $this->ratio($t['--on-color'], $t['--shadow-ink']), "$look: --on-color on --shadow-ink ({$t['--shadow-ink']})");

            $page = PanelPalette::rgb($t['--app-bg']);
            if (PanelPalette::luminance($page) < 0.05) {
                $scrim = PanelPalette::mix($page, PanelPalette::rgb($t['--shadow-ink']), 0.5);
                $this->assertLessThan(0.05, PanelPalette::luminance($scrim), "$look: half a scrim over a dark page ({$t['--app-bg']}) leaves it dark, it does not grey it out");
            }
        }
    }

    public function test_the_ink_holds_for_a_spread_of_sixes_light_pages_dark_pages_and_mid_grey_text(): void
    {
        mt_srand(20261104);
        $at = fn (float $h, float $s, float $l): string => PanelPalette::hex(PanelPalette::fromHsl($h, $s, $l));
        for ($i = 0; $i < 60; $i++) {
            $h = (float) mt_rand(0, 359);
            $lightPage = mt_rand(0, 2) > 0;
            $six = [
                'primary' => $at($h, mt_rand(0, 100) / 100, mt_rand(8, 95) / 100),
                'secondary' => $at(fmod($h + mt_rand(0, 359), 360), mt_rand(0, 100) / 100, mt_rand(8, 95) / 100),
                'background' => $lightPage ? $at($h, mt_rand(0, 60) / 100, mt_rand(55, 100) / 100) : $at($h, mt_rand(0, 60) / 100, mt_rand(0, 30) / 100),
                'card' => $lightPage ? $at($h, mt_rand(0, 40) / 100, mt_rand(70, 100) / 100) : $at($h, mt_rand(0, 60) / 100, mt_rand(0, 35) / 100),
                'text' => $lightPage ? $at($h, mt_rand(0, 60) / 100, mt_rand(0, 60) / 100) : $at($h, mt_rand(0, 60) / 100, mt_rand(40, 100) / 100),
                'header' => $at($h, mt_rand(0, 60) / 100, mt_rand(0, 100) / 100),
            ];
            foreach (PanelTheme::tokens($six) as $look => $t) {
                $this->assertGreaterThanOrEqual(4.5, $this->ratio($t['--on-color'], $t['--shadow-ink']), "set $i " . json_encode($six) . " $look: --on-color on --shadow-ink");
            }
        }
    }

    #[DataProvider('sixes')]
    public function test_a_brand_colour_too_pale_to_be_seen_outlines_its_button_and_one_that_is_seen_does_not(array $six): void
    {
        foreach (PanelTheme::tokens($six) as $look => $t) {
            if ($t['--accent-edge'] === $t['--accent']) {
                $this->assertSame('transparent', $t['--accent-outline'], "$look: the fill is its own outline");

                continue;
            }
            $this->assertSame($t['--accent-edge'], $t['--accent-outline'], "$look: a pale brand colour is outlined by its edge colour");
            foreach (['--app-bg', '--surface'] as $surface) {
                $this->assertGreaterThanOrEqual(3.0, $this->ratio($t['--accent-outline'], $t[$surface]), "$look --accent-outline on $surface");
            }
        }
    }

    /** a tone (or the brand colour) written as text reads on every surface and on its own soft fill (a chip, the done step of a wizard: the tint over the card or the page) */
    private function assertToneTexts(array $t, string $label): void
    {
        foreach (['accent', 'success', 'danger', 'warning', 'info'] as $tone) {
            foreach (['--app-bg', '--surface', '--surface-raised', '--surface-sunken'] as $surface) {
                $this->assertGreaterThanOrEqual(4.5, $this->ratio($t["--$tone-text"], $t[$surface]), "$label: --$tone-text on $surface");
            }
        }
        foreach (['success' => 0.15, 'danger' => 0.15, 'warning' => 0.16, 'info' => 0.15] as $tone => $share) {
            foreach (['--surface', '--app-bg'] as $surface) {
                $tint = PanelPalette::hex(PanelPalette::mix(PanelPalette::rgb($t[$surface]), PanelPalette::rgb($t["--$tone"]), $share));
                $this->assertGreaterThanOrEqual(4.5, $this->ratio($t["--$tone-text"], $tint), "$label: --$tone-text on the $tone chip over $surface");
            }
        }
    }

    /**
     * The idle label of a segmented control, a pill tab or a bar's caption is the secondary text on the track those draw (--tint-2: 9% of the text colour over
     * the surface it sits on, darker than any surface): it reaches 4.5:1 there too. It was 4.38:1 on the stat cards of a pastel page.
     */
    private function assertSecondaryOnTracks(array $t, string $label): void
    {
        foreach (['--app-bg', '--surface', '--surface-raised', '--surface-sunken'] as $surface) {
            $track = PanelPalette::hex(PanelPalette::mix(PanelPalette::rgb($t[$surface]), PanelPalette::rgb($t['--text-primary']), 0.09));
            $this->assertGreaterThanOrEqual(4.5, $this->ratio($t['--text-secondary'], $track), "$label: --text-secondary on the track over $surface ($track)");
        }
    }

    #[DataProvider('sixes')]
    public function test_the_secondary_text_reaches_four_and_a_half_on_the_track_of_a_segmented_control_for_any_six(array $six): void
    {
        foreach (PanelTheme::tokens($six) as $look => $t) {
            $this->assertSecondaryOnTracks($t, $look);
        }
    }

    #[DataProvider('sixes')]
    public function test_the_text_on_each_fill_and_the_fill_under_the_pointer_read_for_any_six(array $six): void
    {
        foreach (PanelTheme::tokens($six) as $look => $t) {
            $this->assertFills($t, $look);
        }
    }

    #[DataProvider('sixes')]
    public function test_a_tone_written_as_text_reads_on_every_surface_for_any_six(array $six): void
    {
        foreach (PanelTheme::tokens($six) as $look => $t) {
            $this->assertToneTexts($t, $look);
        }
    }

    public function test_the_fills_and_the_tone_texts_hold_for_a_spread_of_brand_sets(): void
    {
        mt_srand(20261104);
        $at = fn (float $h, float $s, float $l): string => PanelPalette::hex(PanelPalette::fromHsl($h, $s, $l));
        for ($i = 0; $i < 40; $i++) {
            $h = (float) mt_rand(0, 359);
            $lightPage = mt_rand(0, 3) > 0;
            $six = [
                'primary' => $at($h, mt_rand(45, 95) / 100, mt_rand(30, 62) / 100),
                'secondary' => $at(fmod($h + mt_rand(20, 200), 360), mt_rand(45, 95) / 100, mt_rand(35, 60) / 100),
                'background' => $lightPage ? $at($h, mt_rand(5, 40) / 100, mt_rand(90, 98) / 100) : $at($h, mt_rand(10, 40) / 100, mt_rand(5, 14) / 100),
                'card' => $lightPage ? '#FFFFFF' : $at($h, mt_rand(10, 40) / 100, mt_rand(10, 20) / 100),
                'text' => $lightPage ? $at($h, mt_rand(10, 40) / 100, mt_rand(6, 16) / 100) : $at($h, mt_rand(10, 30) / 100, mt_rand(88, 96) / 100),
                'header' => $lightPage ? $at($h, mt_rand(5, 40) / 100, mt_rand(88, 100) / 100) : $at($h, mt_rand(10, 40) / 100, mt_rand(8, 18) / 100),
            ];
            foreach (PanelTheme::tokens($six) as $look => $t) {
                $this->assertFills($t, "set $i " . json_encode($six) . " $look");
                $this->assertToneTexts($t, "set $i " . json_encode($six) . " $look");
                $this->assertSecondaryOnTracks($t, "set $i " . json_encode($six) . " $look");
            }
        }
    }
}
